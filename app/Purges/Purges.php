<?php

declare(strict_types=1);

namespace App\Purges;

use App\Entities\Entity;
use App\Entities\EntityRevision;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceObject;
use App\Evidence\EvidenceState;
use App\Evidence\Keys;
use App\Evidence\ObjectStore;
use App\Incidents\Incident;
use App\Incidents\IncidentOwnership;
use App\Incidents\OwnedTable;
use App\Models\Principal;
use App\Observations\Observation;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Redactions\RedactionReviews;
use App\Support\Scalar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Throwable;

/** Administrator Purge (ADR 0048). `run` is safe to run again after any crash: every step is guarded by what is already done. */
final class Purges
{
    /** Owned tables whose rows stay as tombstones; every other owned table's rows are deleted. */
    private const array TOMBSTONED = ['incidents', 'evidence_items', 'observations'];

    public function __construct(private readonly ObjectStore $store, private readonly RedactionReviews $redactions) {}

    /**
     * @return array{bool, Purge} whether this call created the Purge, and the Purge now covering the record (an earlier one, or the
     *                            one that took its parent Incident, when it was purged before)
     */
    public function request(Principal $by, PurgeTarget $target, string $reason): array
    {
        $existing = $this->covering($target);
        if ($existing !== null) {
            return [false, $existing];
        }

        try {
            $purge = DB::transaction(function () use ($by, $target, $reason): Purge {
                $purge = Purge::query()->create([
                    'subject_type' => $target->subject,
                    'subject_id' => $target->id,
                    'subject_reference' => $target->reference,
                    'incident_reference' => $target->incidentReference,
                    'reason' => $reason,
                    'requested_by' => $by->id,
                    'requested_at' => Date::now(),
                ]);
                AuditTrail::append(self::auditType($target->subject), $target->id, AuditAction::PurgeRequested, $by->id, null, ['purge_id' => $purge->id, 'reason' => $reason]);

                return $purge;
            });
        } catch (UniqueConstraintViolationException) {
            return [false, $this->covering($target) ?? throw new LogicException('A Purge for this record vanished.')];
        }

        return [true, $purge];
    }

    public function run(string $purgeId): void
    {
        $purge = Purge::query()->findOrFail($purgeId);
        if ($purge->completed_at !== null) {
            return;
        }

        try {
            match ($purge->subject_type) {
                PurgeSubject::EvidenceItem => $this->purgeEvidenceItem($purge),
                PurgeSubject::Observation => $this->purgeObservation($purge),
                PurgeSubject::Incident => $this->purgeIncident($purge),
            };
            $this->forgetStoredResponses($purge);
            DB::transaction(function () use ($purge): void {
                DB::table('purges')->where('id', $purge->id)->update(['completed_at' => Date::now(), 'last_error' => null]);
                AuditTrail::append(AuditEntity::Purges, $purge->id, AuditAction::Completed, null, null, ['subject' => $purge->subject_reference]);
            });
        } catch (Throwable $e) {
            DB::table('purges')->where('id', $purge->id)->update(['last_error' => mb_substr($e->getMessage(), 0, 2000)]);
            throw $e;
        }
    }

    private function covering(PurgeTarget $target): ?Purge
    {
        $own = Purge::query()->where('subject_type', $target->subject->value)->where('subject_id', $target->id)->first();
        if ($own !== null) {
            return $own;
        }
        $tombstone = Tombstone::query()->where('record_type', $target->subject->value)->where('record_id', $target->id)->first();

        return $tombstone === null ? null : Purge::query()->findOrFail($tombstone->purge_id);
    }

    private function purgeEvidenceItem(Purge $purge): void
    {
        $closure = $this->derivedClosure([$purge->subject_id]);
        $this->purgeEvidence($purge, $closure);
        $this->purgeObservations($purge, $this->observationsLeftWithoutEvidence($closure));
        $this->queueRedactionReviews($purge, $this->observationsCiting($closure));
    }

    /**
     * Assertions and Published Reports keep quoting what went; a Reviewer decides whether any needs revising (ADR 0053).
     *
     * @param  list<string>  $observationIds
     */
    private function queueRedactionReviews(Purge $purge, array $observationIds): void
    {
        $incidentId = Incident::findByIdOrReference($purge->incident_reference)?->id;
        $incidentId === null || $this->redactions->queue($purge, $incidentId, $observationIds);
    }

    /**
     * @param  list<string>  $itemIds
     * @return list<string>
     */
    private function observationsCiting(array $itemIds): array
    {
        return array_values(array_map(static fn (mixed $id): string => Scalar::string($id), DB::table('observation_evidence')->whereIn('evidence_item_id', $itemIds)->distinct()->pluck('observation_id')->all()));
    }

    private function purgeObservation(Purge $purge): void
    {
        $this->purgeObservations($purge, [$purge->subject_id]);
        $this->queueRedactionReviews($purge, [$purge->subject_id]);
    }

    private function purgeIncident(Purge $purge): void
    {
        if (Incident::query()->where('parent_id', $purge->subject_id)->whereNull('purged_at')->exists()) {
            throw new LogicException("{$purge->subject_reference} still has sub-incidents; Purge them first.");
        }

        // Writes are refused from the request on, but one already in flight then may land after the first sweep.
        $this->sweepIncident($purge);
        $this->sweepIncident($purge);

        $this->blankIncident($purge);
    }

    private function sweepIncident(Purge $purge): void
    {
        $this->purgeEvidence($purge, self::keys(EvidenceItem::query()->where('incident_id', $purge->subject_id)));
        $this->purgeObservations($purge, self::keys(Observation::query()->where('incident_id', $purge->subject_id)));

        // A head and its Revisions point at each other, so the head lets go of its Revision before either is deleted.
        $tables = IncidentOwnership::tables();
        foreach ($tables as $owned) {
            if (Schema::hasColumn($owned->table, 'current_revision_id')) {
                DB::table($owned->table)->whereIn('id', $owned->idsFor([$purge->subject_id]))->update(['current_revision_id' => null]);
            }
        }
        foreach (array_reverse($tables) as $owned) {
            if (! in_array($owned->table, self::TOMBSTONED, true)) {
                $this->deleteOwned($owned, $purge);
            }
        }

        // Runs outlive the Incident (Observations of other Incidents may name them), so only their free text goes.
        Purging::within(static function () use ($purge): void {
            $runs = array_values(array_map(static fn (mixed $id): string => Scalar::string($id), DB::table('agent_runs')->where('incident_id', $purge->subject_id)->where('purpose', '<>', '[purged]')->pluck('id')->all()));
            Purging::clearAuditContent('agent_runs', $runs);
            DB::table('agent_runs')->whereIn('id', $runs)->update(['purpose' => '[purged]']);
        });

        $this->trimEstate($purge);
    }

    /**
     * Entities and Vulnerabilities stay (the estate outlives any Incident), but what only this Incident put there goes: Instances no
     * Incident holds any more, and the newest Revisions an Agent Run of this Incident recorded (ADR 0053). A Revision a person or another Incident's
     * Run recorded after those is built on them, so it and everything before it stays, as does any Revision that changed a merge.
     */
    private function trimEstate(Purge $purge): void
    {
        $runs = array_values(array_map(static fn (mixed $id): string => Scalar::string($id), DB::table('agent_runs')->where('incident_id', $purge->subject_id)->pluck('id')->all()));
        if ($runs !== []) {
            foreach ([['entities', 'entity_revisions'], ['vulnerabilities', 'vulnerability_revisions']] as [$head, $revisions]) {
                foreach (DB::table($revisions)->whereIn('agent_run_id', $runs)->where('number', '>', 1)->distinct()->pluck('record_id') as $recordId) {
                    $this->trimTrailingRevisions($head, $revisions, Scalar::string($recordId), $runs);
                }
            }
        }

        Purging::within(static function (): void {
            $orphans = array_values(array_map(static fn (mixed $id): string => Scalar::string($id), DB::table('vulnerability_instances')
                ->whereNotExists(static fn (QueryBuilder $linked): QueryBuilder => $linked->selectRaw('1')->from('vulnerability_instance_incidents')->whereColumn('vulnerability_instance_incidents.instance_id', 'vulnerability_instances.id'))
                ->pluck('id')->all()));
            if ($orphans !== []) {
                Purging::clearAuditContent('vulnerability_instances', $orphans);
                DB::table('vulnerability_instances')->whereIn('id', $orphans)->delete();
            }
        });
    }

    /**
     * @param  list<string>  $runs  the Agent Runs of the purged Incident
     */
    private function trimTrailingRevisions(string $head, string $revisions, string $recordId, array $runs): void
    {
        /** @var list<array{id: string, number: int, run: string|null, merged: mixed}> $all newest first */
        $all = [];
        foreach (DB::table($revisions)->where('record_id', $recordId)->orderByDesc('number')->get(['id', 'number', 'agent_run_id', 'payload']) as $row) {
            $payload = json_decode(Scalar::string($row->payload), true);
            $all[] = ['id' => Scalar::string($row->id), 'number' => Scalar::int($row->number), 'run' => $row->agent_run_id === null ? null : Scalar::string($row->agent_run_id), 'merged' => is_array($payload) ? ($payload['merged_into'] ?? null) : null];
        }

        $trailing = [];
        foreach ($all as $revision) {
            if ($revision['number'] === 1 || ! in_array($revision['run'], $runs, true)) {
                break;
            }
            $trailing[] = $revision;
        }
        $survivor = $trailing === [] ? null : array_find($all, static fn (array $revision): bool => $revision['number'] === $trailing[array_key_last($trailing)]['number'] - 1);
        if ($survivor === null || array_any($trailing, static fn (array $revision): bool => $revision['merged'] !== $survivor['merged'])) {
            return;
        }

        try {
            Purging::within(static function () use ($head, $revisions, $recordId, $trailing, $survivor): void {
                DB::table($head)->where('id', $recordId)->update(['current_revision_id' => $survivor['id']]);
                DB::table($revisions)->whereIn('id', array_column($trailing, 'id'))->delete();
                Purging::clearAuditContent($head, [$recordId]);
                if ($head === 'entities') {
                    Entity::query()->findOrFail($recordId)->revisionAppended(EntityRevision::query()->whereKey($survivor['id'])->firstOrFail());
                }
            });
        } catch (UniqueConstraintViolationException|QueryException) {
            // Another Entity has taken an identifier the earlier Revision held: the later Revisions stay rather than break the registry.
        }
    }

    /**
     * Remove the bytes of these Evidence Items and blank them; Items already purged are skipped.
     *
     * @param  list<string>  $itemIds
     */
    private function purgeEvidence(Purge $purge, array $itemIds): void
    {
        $items = EvidenceItem::query()->whereIn('id', $itemIds)->get();
        if ($items->contains(static fn (EvidenceItem $item): bool => $item->state === EvidenceState::Verifying)) {
            throw new LogicException('An Evidence Item is still being verified; its Purge resumes when verification ends.');
        }

        foreach ($items as $item) {
            if ($item->state === EvidenceState::Purged) {
                continue;
            }
            if ($item->upload_id !== null) {
                $this->store->abortMultipart(Keys::staging($item), $item->upload_id);
            }
            $this->store->deleteAllVersions(Keys::staging($item));
        }

        $live = $items->reject(static fn (EvidenceItem $item): bool => $item->state === EvidenceState::Purged);
        foreach ($live->whereNotNull('evidence_object_id')->groupBy('evidence_object_id') as $objectId => $group) {
            $this->purgeObject(Scalar::string($objectId), array_values(array_map(static fn (EvidenceItem $item): string => $item->id, $group->all())), $itemIds, $purge);
        }
        $this->blankItems($purge, array_values(array_map(static fn (EvidenceItem $item): string => $item->id, $live->whereNull('evidence_object_id')->all())), null);
    }

    /**
     * Remove the stored bytes unless an Evidence Item outside this Purge shares them, then blank the Items that named them. The
     * digest lock is the one verification takes, so a new Item with the same bytes cannot be told "already stored" mid-removal.
     *
     * @param  list<string>  $itemIds  the Items of this Purge that hold the object
     * @param  list<string>  $purgedIds  every Item this Purge covers
     */
    private function purgeObject(string $objectId, array $itemIds, array $purgedIds, Purge $purge): void
    {
        $object = EvidenceObject::query()->find($objectId);
        if ($object === null) {
            $this->blankItems($purge, $itemIds, null);

            return;
        }

        $lock = crc32($object->sha256);
        DB::select('select pg_advisory_lock(?::bigint)', [$lock]);
        try {
            $shared = EvidenceItem::query()->where('evidence_object_id', $objectId)->whereNotIn('id', $purgedIds)->exists();
            if (! $shared) {
                $this->store->deleteAllVersions($object->key);
            }
            $this->blankItems($purge, $itemIds, $shared ? null : $object);
        } finally {
            DB::select('select pg_advisory_unlock(?::bigint)', [$lock]);
        }
    }

    /** @param list<string> $itemIds */
    private function blankItems(Purge $purge, array $itemIds, ?EvidenceObject $removing): void
    {
        if ($itemIds === [] && $removing === null) {
            return;
        }

        Purging::within(function () use ($purge, $itemIds, $removing): void {
            $items = EvidenceItem::query()->whereIn('id', $itemIds)->where('state', '<>', EvidenceState::Purged->value)->lockForUpdate()->get();
            $cleared = 0;
            foreach ($items as $item) {
                $this->tombstone($purge, PurgeSubject::EvidenceItem, $item->id, $item->reference, $this->incidentReferenceOf($purge, $item->incident_id), $item->actual_sha256 ?? $item->claimed_sha256);
                $cleared = Purging::clearAuditContent('evidence_items', [$item->id]);
                DB::table('evidence_items')->where('id', $item->id)->update([
                    'state' => EvidenceState::Purged->value,
                    'source' => '',
                    'original_path' => '',
                    'collector' => '',
                    'source_uri' => null,
                    'upload_id' => null,
                    'part_size' => null,
                    'evidence_object_id' => null,
                    'failure' => null,
                    'updated_at' => Date::now(),
                ]);
                AuditTrail::append(AuditEntity::EvidenceItems, $item->id, AuditAction::Purged, $purge->requested_by, null, ['purge_id' => $purge->id, 'reason' => $purge->reason, 'audit_rows_cleared' => $cleared]);
            }
            if ($removing !== null && ! EvidenceItem::query()->where('evidence_object_id', $removing->id)->exists()) {
                Purging::clearAuditContent('evidence_objects', [$removing->id]);
                DB::table('evidence_objects')->where('id', $removing->id)->delete();
            }
        });
    }

    /**
     * Blank the content of these Observations; those already purged are skipped.
     *
     * @param  list<string>  $observationIds
     */
    private function purgeObservations(Purge $purge, array $observationIds): void
    {
        foreach (array_chunk($observationIds, 500) as $chunk) {
            Purging::within(function () use ($purge, $chunk): void {
                $observations = Observation::query()->whereIn('id', $chunk)->whereNull('purged_at')->lockForUpdate()->get();
                foreach ($observations as $observation) {
                    $this->tombstone($purge, PurgeSubject::Observation, $observation->id, $observation->reference, $this->incidentReferenceOf($purge, $observation->incident_id), $observation->fingerprint);
                    $cleared = Purging::clearAuditContent('observations', [$observation->id]);
                    DB::table('observation_entities')->where('observation_id', $observation->id)->delete();
                    DB::table('observations')->where('id', $observation->id)->update(['summary' => null, 'event' => null, 'source_fields' => '{}', 'purged_at' => Date::now()]);
                    AuditTrail::append(AuditEntity::Observations, $observation->id, AuditAction::Purged, $purge->requested_by, null, ['purge_id' => $purge->id, 'reason' => $purge->reason, 'audit_rows_cleared' => $cleared]);
                }
            });
        }
    }

    private function blankIncident(Purge $purge): void
    {
        Purging::within(function () use ($purge): void {
            $incident = Incident::query()->whereKey($purge->subject_id)->whereNull('purged_at')->lockForUpdate()->first();
            if ($incident === null) {
                return;
            }
            $this->tombstone($purge, PurgeSubject::Incident, $incident->id, $incident->reference, $incident->reference, null);
            $cleared = Purging::clearAuditContent('incidents', [$incident->id]);
            DB::table('incidents')->where('id', $incident->id)->update(['title' => '[purged]', 'summary' => null, 'purged_at' => Date::now()]);
            AuditTrail::append(AuditEntity::Incidents, $incident->id, AuditAction::Purged, $purge->requested_by, null, ['purge_id' => $purge->id, 'reason' => $purge->reason, 'audit_rows_cleared' => $cleared]);
        });
    }

    private function deleteOwned(OwnedTable $owned, Purge $purge): void
    {
        while (true) {
            /** @var list<string> $ids */
            $ids = $owned->idsFor([$purge->subject_id])->limit(1000)->pluck('id')->all();
            if ($ids === []) {
                return;
            }
            Purging::within(static function () use ($owned, $ids, $purge): void {
                // Content goes, the entries stay: remember whose they were so the Incident's audit export still lists them.
                DB::table('purge_audit_history')->insertOrIgnore(array_map(static fn (string $id): array => ['purge_id' => $purge->id, 'incident_reference' => $purge->incident_reference, 'entity_type' => $owned->table, 'entity_id' => $id], $ids));
                Purging::clearAuditContent($owned->table, $ids);
                DB::table($owned->table)->whereIn('id', $ids)->delete();
            });
        }
    }

    private function tombstone(Purge $purge, PurgeSubject $type, string $id, string $reference, string $incidentReference, ?string $digest): void
    {
        Tombstone::query()->firstOrCreate(['record_type' => $type, 'record_id' => $id], [
            'purge_id' => $purge->id,
            'reference' => $reference,
            'incident_reference' => $incidentReference,
            'digest' => $digest,
            'purged_by' => $purge->requested_by,
            'purged_at' => Date::now(),
            'reason' => $purge->reason,
        ]);
    }

    private function incidentReferenceOf(Purge $purge, string $incidentId): string
    {
        return $purge->subject_type === PurgeSubject::Incident ? $purge->incident_reference : Scalar::string(Incident::query()->findOrFail($incidentId)->reference);
    }

    /**
     * The Items and everything derived from them, at any depth.
     *
     * @param  list<string>  $rootIds
     * @return list<string>
     */
    private function derivedClosure(array $rootIds): array
    {
        $rows = DB::select(<<<'SQL'
            with recursive tree(id) as (
                select id from evidence_items where id = any (?::uuid[])
                union
                select e.id from evidence_items e join tree t on e.derived_from_evidence_item_id = t.id
            )
            select id from tree
            SQL, ['{'.implode(',', $rootIds).'}']);

        /** @var list<object{id: string}> $rows */
        return array_map(static fn (object $row): string => $row->id, $rows);
    }

    /**
     * Observations that cite one of these Items and no Evidence Item that survives, so nothing of theirs is left to rest on.
     *
     * @param  list<string>  $itemIds
     * @return list<string>
     */
    private function observationsLeftWithoutEvidence(array $itemIds): array
    {
        $rows = DB::select(<<<'SQL'
            select distinct oe.observation_id from observation_evidence oe
            where oe.evidence_item_id = any (?::uuid[])
            and not exists (
                select 1 from observation_evidence other join evidence_items i on i.id = other.evidence_item_id
                where other.observation_id = oe.observation_id and i.state <> 'purged' and not (i.id = any (?::uuid[]))
            )
            SQL, ['{'.implode(',', $itemIds).'}', '{'.implode(',', $itemIds).'}']);

        /** @var list<object{observation_id: string}> $rows */
        return array_map(static fn (object $row): string => $row->observation_id, $rows);
    }

    /** Stored API responses can repeat purged content: every one scoped to the Incident goes, and so does any that names a record this Purge took. */
    private function forgetStoredResponses(Purge $purge): void
    {
        $incidentId = $purge->subject_type === PurgeSubject::Incident ? $purge->subject_id : Incident::findByIdOrReference($purge->incident_reference)?->id;
        $incidentId === null || DB::table('idempotency_keys')->where('scope_incident_id', $incidentId)->delete();

        $names = Tombstone::query()->where('purge_id', $purge->id)->get()->flatMap(static fn (Tombstone $t): array => [$t->record_id, $t->reference])->all();
        if ($purge->subject_type === PurgeSubject::Incident) {
            array_push($names, $purge->subject_id, $purge->subject_reference);
        }
        foreach (array_chunk(array_values(array_unique($names)), 100) as $chunk) {
            DB::table('idempotency_keys')->whereRaw('response_body ~ ?', ['\y('.implode('|', array_map(preg_quote(...), $chunk)).')\y'])->delete();
        }
    }

    /**
     * @param  Builder<EvidenceItem>|Builder<Observation>  $query
     * @return list<string>
     */
    private static function keys(Builder $query): array
    {
        return array_values(array_map(static fn (mixed $key): string => Scalar::string($key), $query->pluck('id')->all()));
    }

    private static function auditType(PurgeSubject $subject): AuditEntity
    {
        return match ($subject) {
            PurgeSubject::Incident => AuditEntity::Incidents,
            PurgeSubject::EvidenceItem => AuditEntity::EvidenceItems,
            PurgeSubject::Observation => AuditEntity::Observations,
        };
    }
}
