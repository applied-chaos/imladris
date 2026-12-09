<?php

declare(strict_types=1);

namespace App\Purges;

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Incidents\Incident;
use App\Observations\Observation;
use Illuminate\Support\Facades\DB;

/** Records a Purge has taken or is taking (ADR 0048): they take no writes and no new citations from the moment it is requested. */
final class Frozen
{
    public static function incident(Incident $incident): bool
    {
        return $incident->purged_at !== null || self::requested(PurgeSubject::Incident, [$incident->id]);
    }

    /** Purged, or it or the Item it was derived from (at any depth) has a Purge requested. */
    public static function evidenceItem(EvidenceItem $item): bool
    {
        if ($item->state === EvidenceState::Purged) {
            return true;
        }
        $rows = DB::select(<<<'SQL'
            with recursive up(id, source_id) as (
                select id, derived_from_evidence_item_id from evidence_items where id = ?
              union
                select e.id, e.derived_from_evidence_item_id from evidence_items e join up on e.id = up.source_id
            )
            select id from up
            SQL, [$item->id]);

        return self::requested(PurgeSubject::EvidenceItem, array_map(static fn (object $row): string => property_exists($row, 'id') && is_string($row->id) ? $row->id : '', $rows));
    }

    /** Purged, its own Purge requested, or every Evidence Item it cites is frozen (a Purge of that Evidence takes it). */
    public static function observation(Observation $observation): bool
    {
        if ($observation->purged_at !== null || self::requested(PurgeSubject::Observation, [$observation->id])) {
            return true;
        }
        $items = EvidenceItem::query()->whereIn('id', DB::table('observation_evidence')->where('observation_id', $observation->id)->select('evidence_item_id'))->get();

        return $items->isNotEmpty() && $items->every(static fn (EvidenceItem $item): bool => self::evidenceItem($item));
    }

    /** @param list<string> $ids */
    private static function requested(PurgeSubject $subject, array $ids): bool
    {
        return Purge::query()->where('subject_type', $subject->value)->whereIn('subject_id', $ids)->exists();
    }
}
