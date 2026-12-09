<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Agents\AgentRun;
use App\Assertions\Assertion;
use App\Assertions\AssertionRevision;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Estate\EntityState;
use App\Estate\StateDimension;
use App\Http\Api\ApiException;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Records\StaleRecord;
use App\Revisions\RevisionContext;
use App\Revisions\Revisions;
use App\Revisions\StaleRevision;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class Investigations
{
    public function __construct(private readonly Revisions $revisions, private readonly Entities $entities) {}

    public function open(Incident $incident, InvestigationContent $content, RevisionContext $context): Investigation
    {
        return $this->revisions->create(Investigation::class, $this->payload($content), $context, ['incident_id' => $incident->id]);
    }

    /**
     * Throws `StaleRevision` when `$basedOn` is no longer current.
     *
     * @throws StaleRevision
     */
    public function revise(Investigation $investigation, InvestigationContent $content, string $basedOn, RevisionContext $context): Investigation
    {
        if ($investigation->current_revision_id !== $basedOn) {
            throw new StaleRevision($investigation);
        }

        $current = $investigation->current;
        assert($current instanceof InvestigationRevision);
        $from = $current->typed()->status;
        if (! $from->canMoveTo($content->status)) {
            $allowed = implode(', ', array_map(static fn (InvestigationStatus $s): string => $s->value, $from->next()));
            $message = "An Investigation that is {$from->value} cannot become {$content->status->value}; it may become: {$allowed}.";
            throw new ApiException(422, 'investigation.invalid_transition', $message, ['status' => [$message]]);
        }

        return $this->revisions->append($investigation, $this->payload($content), $basedOn, $context);
    }

    public function raise(Investigation $investigation, string $question, RevisionContext $context): OpenQuestion
    {
        return OpenQuestion::query()->create([
            'incident_id' => $investigation->incident_id,
            'investigation_id' => $investigation->id,
            'question' => $question,
            'status' => OpenQuestionStatus::Open,
            'raised_in_run_id' => $context->agentRunId,
            'raised_by_id' => $context->author->id,
            'author_id' => $context->author->id,
        ]);
    }

    /**
     * Moves an Open Question to a status. An answer goes with `answered` and with nothing else.
     *
     * @throws StaleRecord
     */
    public function settle(OpenQuestion $question, OpenQuestionStatus $status, ?string $answer, int $version, RevisionContext $context): OpenQuestion
    {
        if ($status === OpenQuestionStatus::Answered && $answer === null) {
            $message = 'An answered question needs its answer.';
            throw new ApiException(422, 'validation.failed', $message, ['answer' => [$message]]);
        }

        return $question->change($version, ['status' => $status, 'answer' => $status === OpenQuestionStatus::Answered ? $answer : null], $context->author);
    }

    /**
     * Links an Agent Run or an Assertion. Linking what is already linked returns the existing link (`created` false), so a retry
     * is safe. A Run is `$reference` (its id) or, for an Agent with an open Run, left out to mean that one.
     *
     * @return array{InvestigationLink, bool} the link and whether this call created it
     */
    public function link(Investigation $investigation, InvestigationLinkKind $kind, ?string $reference, RevisionContext $context): array
    {
        $attributes = match ($kind) {
            InvestigationLinkKind::AgentRun => ['agent_run_id' => $this->run($investigation, $reference, $context)->id],
            InvestigationLinkKind::Assertion => ['assertion_id' => $this->assertion($investigation, $reference)->id],
            InvestigationLinkKind::CoverageStateAssertion => ['assertion_id' => $this->coverage($investigation, $reference)->id],
        };

        if (($found = $this->existingLink($investigation, $kind, $attributes)) !== null) {
            return [$found, false];
        }

        try {
            $link = DB::transaction(static function () use ($investigation, $kind, $attributes, $context): InvestigationLink {
                $link = InvestigationLink::query()->create([
                    ...$attributes,
                    'investigation_id' => $investigation->id,
                    'kind' => $kind,
                    'author_id' => $context->author->id,
                    'written_in_run_id' => $context->agentRunId,
                    'created_at' => Date::now(),
                ]);
                AuditTrail::append(AuditEntity::InvestigationLinks, $link->id, AuditAction::Created, $context->author->id, null, $link->getAttributes());

                return $link;
            });
        } catch (UniqueConstraintViolationException $race) {
            return [$this->existingLink($investigation, $kind, $attributes) ?? throw $race, false];
        }

        return [$link, true];
    }

    /**
     * Removes a link from the Investigation's Briefing. Unlinking what is not linked changes nothing, so a retry is safe; the
     * link row and its audit trail stay, and the same target can be linked again.
     */
    public function unlink(Investigation $investigation, InvestigationLinkKind $kind, ?string $reference, RevisionContext $context): void
    {
        $attributes = match ($kind) {
            InvestigationLinkKind::AgentRun => ['agent_run_id' => $this->knownRun($reference)->id],
            InvestigationLinkKind::Assertion, InvestigationLinkKind::CoverageStateAssertion => ['assertion_id' => $this->assertion($investigation, $reference)->id],
        };

        DB::transaction(function () use ($investigation, $kind, $attributes, $context): void {
            $link = InvestigationLink::query()->where('investigation_id', $investigation->id)->where('kind', $kind->value)->where($attributes)->whereNull('unlinked_at')->lockForUpdate()->first();
            if ($link === null) {
                return;
            }
            $before = $link->getAttributes();
            $changes = ['unlinked_at' => Date::now(), 'unlinked_by_id' => $context->author->id, 'unlinked_in_run_id' => $context->agentRunId];
            InvestigationLink::query()->whereKey($link->id)->update($changes);
            AuditTrail::append(AuditEntity::InvestigationLinks, $link->id, AuditAction::Updated, $context->author->id, $before, [...$before, ...$changes]);
        });
    }

    /**
     * @param  array<string, string>  $attributes  the column that names the target, and its value
     *
     * @phpstan-impure
     */
    private function existingLink(Investigation $investigation, InvestigationLinkKind $kind, array $attributes): ?InvestigationLink
    {
        return InvestigationLink::query()->where('investigation_id', $investigation->id)->where('kind', $kind->value)->where($attributes)->whereNull('unlinked_at')->first();
    }

    private function payload(InvestigationContent $content): InvestigationPayload
    {
        if ($content->status === InvestigationStatus::Concluded && $content->conclusion === null) {
            $message = 'An Investigation is concluded with its conclusion: what it found out.';
            throw new ApiException(422, 'validation.failed', $message, ['conclusion' => [$message]]);
        }

        return new InvestigationPayload(
            $content->question,
            $content->status,
            $this->scope($content->entityReferences),
            $content->windowFrom,
            $content->windowUntil,
            $content->status === InvestigationStatus::Concluded ? $content->conclusion : null,
        );
    }

    /**
     * @param  list<string>  $references
     * @return list<string> Entity ids, merged Entities replaced by the one they were merged into, without repeats
     */
    private function scope(array $references): array
    {
        $ids = [];
        $errors = [];
        foreach ($references as $index => $reference) {
            $entity = Entity::findByIdOrReference($reference);
            if ($entity === null) {
                $errors["entities.{$index}"] = ["No such Entity: {$reference}."];

                continue;
            }
            $ids[] = $this->entities->canonical($entity)->id;
        }
        if ($errors !== []) {
            throw new ApiException(422, 'validation.failed', 'A scope Entity does not exist.', $errors);
        }

        return array_values(array_unique($ids));
    }

    /** A Run is linkable when it was opened in this Incident, or in none by an Agent that holds the Agent Role here. */
    private function run(Investigation $investigation, ?string $reference, RevisionContext $context): AgentRun
    {
        $id = $reference ?? $context->agentRunId;
        $run = $id === null ? null : AgentRun::query()->whereIdOrReference($id)->first();
        $linkable = $run !== null && ($run->incident_id === $investigation->incident_id || ($run->incident_id === null && Standing::of($run->agent)->can(Capability::RunRecord, $investigation->incident)));
        if (! $linkable) {
            $message = $id === null ? 'Name the Agent Run to link; only an Agent writing in a Run may leave it out.' : 'No such Agent Run for this Incident.';
            throw new ApiException(422, 'validation.failed', $message, ['agent_run' => [$message]]);
        }

        return $run;
    }

    private function knownRun(?string $reference): AgentRun
    {
        $run = $reference === null ? null : AgentRun::query()->whereIdOrReference($reference)->first();
        if ($run === null) {
            $message = 'No such Agent Run.';
            throw new ApiException(422, 'validation.failed', $message, ['agent_run' => [$message]]);
        }

        return $run;
    }

    /** A coverage State Assertion is an `entity_state` Assertion whose dimension is coverage. */
    private function coverage(Investigation $investigation, ?string $reference): Assertion
    {
        $assertion = $this->assertion($investigation, $reference);
        $state = EntityState::of(AssertionRevision::query()->findOrFail($assertion->current_revision_id)->typed());
        if ($state?->dimension !== StateDimension::Coverage) {
            $message = 'Only a coverage State Assertion (an entity_state Assertion about the coverage dimension) links as coverage.';
            throw new ApiException(422, 'validation.failed', $message, ['assertion' => [$message]]);
        }

        return $assertion;
    }

    private function assertion(Investigation $investigation, ?string $reference): Assertion
    {
        $assertion = $reference === null ? null : Assertion::query()->where('incident_id', $investigation->incident_id)->whereIdOrReference($reference)->first();
        if ($assertion === null) {
            $message = 'No such Assertion in this Incident.';
            throw new ApiException(422, 'validation.failed', $message, ['assertion' => [$message]]);
        }

        return $assertion;
    }
}
