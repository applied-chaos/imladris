<?php

declare(strict_types=1);

namespace App\Revisions;

use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of heads and Revisions (ADR 0041). Stateless: safe as a shared instance under Octane.
 *
 * Both calls run in one transaction that locks the head, inserts the immutable Revision with a server-set `recorded_at`, points
 * the head at it, lets the head derive rows (`revisionAppended`) and writes the audit row.
 */
final class Revisions
{
    /**
     * A new head with Revision 1. `$attributes` are the head's own columns beyond the Revision pointer (an owning Incident, say).
     *
     * @template TRecord of RevisedRecord
     *
     * @param  class-string<TRecord>  $head
     * @param  array<string, mixed>  $attributes
     * @return TRecord
     */
    public function create(string $head, RevisionPayload $payload, RevisionContext $context, array $attributes = []): RevisedRecord
    {
        return DB::transaction(function () use ($head, $payload, $context, $attributes): RevisedRecord {
            $record = $head::query()->create($attributes);

            return $this->insert($record, $payload, $context, null);
        });
    }

    /**
     * A new Revision on `$head`, if `$basedOn` (a Revision id) is still the current one.
     *
     * @template TRecord of RevisedRecord
     *
     * @param  TRecord  $head
     * @return TRecord
     *
     * @throws StaleRevision
     */
    public function append(RevisedRecord $head, RevisionPayload $payload, string $basedOn, RevisionContext $context): RevisedRecord
    {
        return DB::transaction(function () use ($head, $payload, $basedOn, $context): RevisedRecord {
            $locked = $head::query()->whereKey($head->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->current_revision_id !== $basedOn) {
                throw new StaleRevision($locked);
            }

            return $this->insert($locked, $payload, $context, $basedOn);
        });
    }

    /**
     * @template TRecord of RevisedRecord
     *
     * @param  TRecord  $record
     * @return TRecord
     */
    private function insert(RevisedRecord $record, RevisionPayload $payload, RevisionContext $context, ?string $previousId): RevisedRecord
    {
        $revisionClass = $record::revisionClass();
        $previous = $previousId === null ? null : $revisionClass::query()->findOrFail($previousId);
        // Never earlier than the Revision before it, so "latest recorded_at <= T" always agrees with the number order.
        $now = Date::now();
        $recordedAt = $previous !== null && $previous->recorded_at->greaterThan($now) ? $previous->recorded_at : $now;

        $revision = $revisionClass::query()->create([
            'record_id' => $record->id,
            'number' => ($previous->number ?? 0) + 1,
            'payload' => $payload->toArray(),
            'recorded_at' => $recordedAt,
            'author_id' => $context->author->id,
            'agent_run_id' => $context->agentRunId,
            'reason' => $context->reason,
        ]);

        $record->forceFill(['current_revision_id' => $revision->id])->save();
        $record->setRelation('current', $revision);
        $record->revisionAppended($revision);

        AuditTrail::append(AuditEntity::from($record->getTable()), $record->id, $previous === null ? AuditAction::Created : AuditAction::Updated, $context->author->id, $previous === null ? null : ['revision_id' => $previous->id, 'number' => $previous->number], [
            'revision_id' => $revision->id,
            'number' => $revision->number,
            'payload' => $payload->toArray(),
            'agent_run_id' => $context->agentRunId,
            'reason' => $context->reason,
        ]);

        return $record;
    }
}
