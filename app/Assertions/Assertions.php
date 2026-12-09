<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Incidents\Incident;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Revisions\RevisionContext;
use App\Revisions\Revisions;
use App\Revisions\StaleRevision;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of Assertions and Assessments. Stateless: safe as a shared instance under Octane. Heads and Revisions go through
 * `Revisions`; this adds what only Assertions need: the circular-reasoning check, withdrawal by the proposer, and Assessments.
 *
 * Reviews (`App\Reviews`) set Disposition on top of the Revision a Reviewer looked at; nothing here decides it.
 */
final class Assertions
{
    public function __construct(private readonly Revisions $revisions) {}

    /** @throws AssertionRefused when `$assessment` claims confidence the links do not support */
    public function propose(Incident $incident, AssertionPayload $payload, ?NewAssessment $assessment, RevisionContext $context): Assertion
    {
        $this->checkAssessable($payload, $assessment);

        return DB::transaction(function () use ($incident, $payload, $assessment, $context): Assertion {
            $assertion = $this->revisions->create(Assertion::class, $payload, $context, ['incident_id' => $incident->id, 'type' => $payload->type->value]);
            if ($assessment !== null) {
                $this->record($assertion, $assertion->current_revision_id, $assessment, $context);
            }

            return $assertion;
        });
    }

    /**
     * A new Revision with the whole new content, if `$basedOn` is still current.
     *
     * @throws StaleRevision
     * @throws AssertionRefused when withdrawn, when a link would close a loop, or when `$assessment` is not supported by the links
     */
    public function revise(Assertion $assertion, AssertionPayload $payload, ?NewAssessment $assessment, string $basedOn, RevisionContext $context): Assertion
    {
        $this->checkAssessable($payload, $assessment);

        return DB::transaction(function () use ($assertion, $payload, $assessment, $basedOn, $context): Assertion {
            $locked = $this->lock($assertion, $basedOn);
            $this->checkAcyclic($locked, $payload);
            $revised = $this->revisions->append($locked, $payload, $basedOn, $context);
            if ($assessment !== null) {
                $this->record($revised, $revised->current_revision_id, $assessment, $context);
            }

            return $revised;
        });
    }

    /**
     * The proposer withdraws the Assertion: a new Revision, so the history shows when and why. Withdrawing twice changes nothing.
     *
     * @throws StaleRevision
     * @throws AssertionRefused when the caller is not the proposer
     */
    public function withdraw(Assertion $assertion, string $basedOn, RevisionContext $context): Assertion
    {
        return DB::transaction(function () use ($assertion, $basedOn, $context): Assertion {
            $head = Assertion::query()->whereKey($assertion->id)->lockForUpdate()->firstOrFail();
            if ($head->proposerId() !== $context->author->id) {
                throw new AssertionRefused(AssertionRefusal::NotProposer);
            }
            if ($head->withdrawn) {
                return $head;
            }
            $current = $this->currentPayload($this->lock($head, $basedOn));

            return $this->revisions->append($head, $current->withdrawn(), $basedOn, $context);
        });
    }

    /**
     * Judge the Revision `$basedOn`, which must still be current. A later Assessment of the same Revision supersedes this one.
     *
     * @throws StaleRevision
     * @throws AssertionRefused
     */
    public function assess(Assertion $assertion, string $basedOn, NewAssessment $assessment, RevisionContext $context): AssessmentRecord
    {
        return DB::transaction(function () use ($assertion, $basedOn, $assessment, $context): AssessmentRecord {
            $locked = $this->lock($assertion, $basedOn);
            $this->checkAssessable($this->currentPayload($locked), $assessment);

            return $this->record($locked, $basedOn, $assessment, $context);
        });
    }

    private function record(Assertion $assertion, ?string $revisionId, NewAssessment $assessment, RevisionContext $context): AssessmentRecord
    {
        $record = AssessmentRecord::query()->create([
            'assertion_id' => $assertion->id,
            'assertion_revision_id' => $revisionId,
            'confidence' => $assessment->confidence,
            'rationale' => $assessment->rationale,
            'method' => $assessment->method,
            'author_id' => $context->author->id,
            'agent_run_id' => $context->agentRunId,
            'recorded_at' => Date::now(),
        ]);
        AuditTrail::append(AuditEntity::Assessments, $record->id, AuditAction::Created, $context->author->id, null, [
            'assertion_id' => $assertion->id,
            'assertion_revision_id' => $revisionId,
            'confidence' => $assessment->confidence->value,
            'rationale' => $assessment->rationale,
            'method' => $assessment->method->value,
            'agent_run_id' => $context->agentRunId,
        ]);

        return $record;
    }

    /** The head locked for this write, after checking `$basedOn` is current and the Assertion is not withdrawn. */
    private function lock(Assertion $assertion, string $basedOn): Assertion
    {
        $locked = Assertion::query()->whereKey($assertion->id)->lockForUpdate()->firstOrFail();
        if ($locked->current_revision_id !== $basedOn) {
            throw new StaleRevision($locked);
        }
        if ($locked->withdrawn) {
            throw new AssertionRefused(AssertionRefusal::Withdrawn);
        }

        return $locked;
    }

    private function currentPayload(Assertion $assertion): AssertionPayload
    {
        return AssertionRevision::query()->findOrFail($assertion->current_revision_id)->typed();
    }

    /** A claim with no supporting link is a Hypothesis, so it cannot be low, medium or high: that confidence would rest on nothing. */
    private function checkAssessable(AssertionPayload $payload, ?NewAssessment $assessment): void
    {
        if ($assessment !== null && $assessment->confidence !== Confidence::Unknown && ! $payload->isSupported()) {
            throw new AssertionRefused(AssertionRefusal::Unsupported, ['/assessment/confidence' => [AssertionRefusal::Unsupported->message()]]);
        }
    }

    /**
     * Refuses a link to an Assertion that, through the current links of Assertions, already depends on this one (or is this one).
     * Links name Revisions, so a loop can only close between Assertions; the walk follows each Assertion's current Revision. The
     * advisory lock serialises link writes in the Incident, so two writes that would close a loop between them cannot both pass.
     */
    private function checkAcyclic(Assertion $assertion, AssertionPayload $payload): void
    {
        $targets = [];
        foreach ($payload->links as $index => $link) {
            if ($link->assertionId !== null) {
                $targets[$link->assertionId][] = $index;
            }
        }
        if ($targets === []) {
            return;
        }

        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['assertion-links:'.$assertion->incident_id]);
        $seeds = '{'.implode(',', array_keys($targets)).'}';
        /** @var list<object{seed: string}> $rows */
        $rows = DB::select(<<<'SQL'
            with recursive walk(seed, id) as (
                select s, s from unnest(?::uuid[]) as s
                union
                select w.seed, l.target_assertion_id from walk w
                    join assertions a on a.id = w.id
                    join assertion_links l on l.assertion_revision_id = a.current_revision_id
                    where l.target_assertion_id is not null
            )
            select distinct seed from walk where id = ?
            SQL, [$seeds, $assertion->id]);

        $errors = [];
        foreach ($rows as $row) {
            foreach ($targets[$row->seed] ?? [] as $index) {
                $errors["/links/{$index}"] = [AssertionRefusal::LinkCycle->message()];
            }
        }
        if ($errors !== []) {
            throw new AssertionRefused(AssertionRefusal::LinkCycle, $errors);
        }
    }
}
