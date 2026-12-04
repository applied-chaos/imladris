<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Citations\Citation;
use App\Data\EvidenceCitationData;
use App\Data\EvidenceCitedByData;
use App\Findings\Support\SupportGraphLoader;
use App\Incidents\Incident;
use App\Observations\Observation;
use App\Review\Claim;
use App\Review\ReviewKind;
use App\Review\Reviews;

/** The live claims that cite an item of Evidence; tombstoned Citations, tombstones and merged-away Observations are left out. */
final class CitedBy
{
    public function __construct(private readonly SupportGraphLoader $loader) {}

    public function for(Evidence $evidence): EvidenceCitedByData
    {
        $citations = Citation::query()->where('evidence_id', $evidence->id)->get();
        $rows = [];
        $graph = null;
        foreach ($citations->groupBy(static fn (Citation $c): string => $c->claim_type->value) as $type => $group) {
            $kind = ReviewKind::from((string) $type);
            $byId = [];
            foreach (Reviews::claimScope($kind, $kind->model()::query()->with('author')->whereIn('id', $group->pluck('claim_id')->all()))->get() as $record) {
                $byId[$record->id] = Claim::of($kind, $record);
            }
            foreach ($group as $citation) {
                $claim = $byId[$citation->claim_id] ?? null;
                if ($claim !== null) {
                    $graph ??= $this->loader->load(Incident::query()->findOrFail($evidence->incident_id), []);
                    $summary = $graph->labels[$claim->node()->key()] ?? ($claim->record instanceof Observation ? $claim->record->name : $claim->code);
                    $rows[] = new EvidenceCitationData($claim->code, $kind, $citation->stance, $claim->state, $citation->locator, $summary);
                }
            }
        }
        usort($rows, static fn (EvidenceCitationData $a, EvidenceCitationData $b): int => strnatcmp($a->code, $b->code));

        return new EvidenceCitedByData($rows);
    }
}
