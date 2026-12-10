<?php

declare(strict_types=1);

namespace App\Observations;

use App\Ocsf\Vendor;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Revisions\RevisionContext;
use App\Timeline\Track;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of Observations. `submit()` is idempotent on content: the same Submission (any key, any sender) finds the
 * Observation already stored and returns it as a duplicate. Other tickets that create Observations call this, never `create()`.
 */
final class Observations
{
    /** @return array{SubmitStatus, Observation} */
    public function submit(Submission $submission, RevisionContext $context): array
    {
        $fingerprint = $submission->fingerprint();
        $existing = Observation::query()->where('fingerprint', $fingerprint)->first();
        if ($existing !== null) {
            return [SubmitStatus::Duplicate, $existing];
        }

        try {
            return [SubmitStatus::Created, DB::transaction(fn (): Observation => $this->store($submission, $context, $fingerprint))];
        } catch (UniqueConstraintViolationException $race) {
            $winner = Observation::query()->where('fingerprint', $fingerprint)->first();

            return $winner === null ? throw $race : [SubmitStatus::Duplicate, $winner];
        }
    }

    /** Fixed at submission, so a later change to a default never moves an Observation: the Observation's own, else its Agent's, else its first cited source's. */
    private function track(Submission $submission, RevisionContext $context): ?Track
    {
        if ($submission->track !== null) {
            return $submission->track;
        }
        if ($context->author->default_track !== null) {
            return $context->author->default_track;
        }
        foreach ($submission->evidence as $citation) {
            if ($citation->item->default_track !== null) {
                return $citation->item->default_track;
            }
        }

        return null;
    }

    private function store(Submission $submission, RevisionContext $context, string $fingerprint): Observation
    {
        $time = $submission->time;
        $observation = Observation::query()->create([
            'incident_id' => $submission->incident->id,
            'kind' => $submission->kind,
            'class_uid' => $submission->classUid,
            'ocsf_version' => $submission->kind === ObservationKind::Ocsf ? Vendor::VERSION : null,
            'summary' => $submission->summary,
            'event' => $submission->event,
            'source_fields' => $submission->sourceFields,
            'occurred_earliest' => $time->earliest,
            'occurred_latest' => $time->latest,
            'source_timestamp' => $time->sourceTimestamp,
            'source_timezone' => $time->sourceTimezone,
            'timezone_assumed' => $time->timezoneAssumed,
            'recorded_at' => $time->recordedAt,
            'discovered_at' => $time->discoveredAt,
            'imported_at' => Date::now(),
            'method' => $submission->method,
            'tool' => $submission->tool,
            'tool_version' => $submission->toolVersion,
            'track' => $this->track($submission, $context),
            'agent_run_id' => $context->agentRunId,
            'submitted_by' => $context->author->id,
            'fingerprint' => $fingerprint,
        ]);

        foreach ($submission->evidence as $position => $citation) {
            ObservationEvidence::query()->create(['observation_id' => $observation->id, 'evidence_item_id' => $citation->item->id, 'reference' => (string) $citation->reference, 'position' => $position]);
        }
        foreach ($submission->entities as $link) {
            ObservationEntity::query()->create(['observation_id' => $observation->id, 'entity_id' => $link->entity->id, 'role' => $link->role]);
        }

        // The audit row carries the envelope only: the content columns are what a Purge may later remove (ADR 0048).
        AuditTrail::append(AuditEntity::Observations, $observation->id, AuditAction::Created, $context->author->id, null, array_diff_key($observation->refresh()->getAttributes(), array_flip(['summary', 'event', 'source_fields'])));

        return $observation;
    }
}
