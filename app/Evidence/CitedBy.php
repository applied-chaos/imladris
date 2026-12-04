<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Citations\Citation;
use App\Data\EvidenceCitationData;
use App\Data\EvidenceCitedByData;
use App\Review\Claim;
use App\Review\ReviewKind;
use App\Review\Reviews;

/** The live claims that cite an item of Evidence; tombstoned Citations, tombstones and merged-away Observations are left out. */
final class CitedBy
{
    public function for(Evidence $evidence): EvidenceCitedByData
    {
        $citations = Citation::query()->where('evidence_id', $evidence->id)->get();
        $rows = [];
        foreach ($citations->groupBy(static fn (Citation $c): string => $c->claim_type->value) as $type => $group) {
            $kind = ReviewKind::from((string) $type);
            $byId = [];
            foreach (Reviews::claimScope($kind, $kind->model()::query()->with('author')->whereIn('id', $group->pluck('claim_id')->all()))->get() as $record) {
                $byId[$record->id] = Claim::of($kind, $record);
            }
            foreach ($group as $citation) {
                $claim = $byId[$citation->claim_id] ?? null;
                if ($claim !== null) {
                    $rows[] = new EvidenceCitationData($claim->code, $kind, $citation->stance, $claim->state, $citation->locator);
                }
            }
        }
        usort($rows, static fn (EvidenceCitationData $a, EvidenceCitationData $b): int => strnatcmp($a->code, $b->code));

        return new EvidenceCitedByData($rows);
    }
}
