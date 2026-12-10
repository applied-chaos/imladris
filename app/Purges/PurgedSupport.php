<?php

declare(strict_types=1);

namespace App\Purges;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Finds Observations that a Purge has emptied or whose cited Evidence it has removed, for the Assertions resting on them (ADR 0048). */
final class PurgedSupport
{
    /**
     * @param  list<string>  $observationIds
     * @return array<string, list<PurgedPoint>> by Observation id; an Observation nothing was purged behind has no entry
     */
    public static function among(array $observationIds, ?CarbonImmutable $asOf = null): array
    {
        if ($observationIds === []) {
            return [];
        }

        $own = DB::table('purge_tombstones as t')->where('t.record_type', PurgeSubject::Observation->value)->whereIn('t.record_id', $observationIds)
            ->select('t.record_id as observation_id', 't.reference', 't.purged_at', 't.reason', DB::raw('true as content_gone'));
        $cited = DB::table('purge_tombstones as t')->join('observation_evidence as oe', 'oe.evidence_item_id', '=', 't.record_id')
            ->where('t.record_type', PurgeSubject::EvidenceItem->value)->whereIn('oe.observation_id', $observationIds)
            ->select('oe.observation_id', 't.reference', 't.purged_at', 't.reason', DB::raw('false as content_gone'));

        $found = [];
        foreach ($own->unionAll($cited)->get() as $row) {
            assert(is_string($row->observation_id) && is_string($row->reference) && is_string($row->purged_at) && is_string($row->reason));
            $at = CarbonImmutable::parse($row->purged_at);
            if ($asOf === null || $at <= $asOf) {
                $found[$row->observation_id][] = new PurgedPoint($row->reference, $at, $row->reason, (bool) $row->content_gone);
            }
        }

        // An Observation emptied along with its Evidence is one change, named for the Observation.
        return array_map(static fn (array $points): array => array_any($points, static fn (PurgedPoint $p): bool => $p->contentGone)
            ? array_values(array_filter($points, static fn (PurgedPoint $p): bool => $p->contentGone)) : $points, $found);
    }
}
