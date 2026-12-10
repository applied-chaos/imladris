<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Data\AssertionData;
use App\Evidence\EvidenceVisibility;
use App\Evidence\Sensitivity;
use App\Observations\Retraction;
use App\References\Reference;
use App\References\ReferenceType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The references of the Observations and Evidence Items behind Assertions: never content or bytes, and Evidence the reader may not see is only counted. */
final class SupportReferences
{
    /**
     * Supporting Observations (retractions as of `$asOf` excluded) and the Evidence Items under them for each Assertion. Without
     * `$visibility` (a Report, which reads the same for everyone) only Restricted Evidence is withheld; with it, whatever that reader may not see is.
     *
     * @param  list<AssertionData>  $assertions
     * @return array<string, array{observations: list<string>, items: list<string>, withheld: int}> by Assertion id
     */
    public static function of(array $assertions, ?CarbonImmutable $asOf, ?EvidenceVisibility $visibility = null): array
    {
        if ($assertions === []) {
            return [];
        }
        $chains = SupportChain::walk(array_map(static fn (AssertionData $a): string => $a->revision->id, $assertions));
        $observationIds = [];
        foreach ($chains as $chain) {
            foreach ($chain->supportingObservationIds() as $id) {
                $observationIds[$id] = true;
            }
        }
        $ids = array_keys($observationIds);
        $retracted = Retraction::query()->whereIn('observation_id', $ids)->when($asOf !== null, static fn ($q) => $q->where('retracted_at', '<=', $asOf))->pluck('observation_id')->flip()->all();

        /** @var array<string, int> $references */
        $references = DB::table('observations')->whereIn('id', $ids)->pluck('reference_number', 'id')->map(static fn (mixed $n): int => is_int($n) ? $n : 0)->all();
        /** @var array<string, list<array{id: string, number: int, withheld: bool}>> $itemsBy */
        $itemsBy = [];
        $rows = DB::table('observation_evidence as oe')->join('evidence_items as i', 'i.id', '=', 'oe.evidence_item_id')
            ->whereIn('oe.observation_id', $ids)->select('oe.observation_id', 'i.id', 'i.reference_number', 'i.sensitivity', 'i.derived_from_evidence_item_id')->get();
        foreach ($rows as $row) {
            assert(is_string($row->observation_id) && is_string($row->id) && is_int($row->reference_number));
            $restricted = $row->sensitivity === Sensitivity::Restricted->value;
            $withheld = $visibility === null
                ? $restricted
                : ! ($visibility->seesOriginals() || $row->derived_from_evidence_item_id !== null) || ($restricted && ! $visibility->readsRestricted());
            $itemsBy[$row->observation_id][] = ['id' => $row->id, 'number' => $row->reference_number, 'withheld' => $withheld];
        }

        $out = [];
        foreach ($assertions as $a) {
            $observations = [];
            $items = [];
            $withheld = [];
            foreach ($chains[$a->revision->id]->supportingObservationIds() as $observationId) {
                if (isset($retracted[$observationId])) {
                    continue;
                }
                $number = $references[$observationId] ?? 0;
                $observations[$number] = (string) new Reference(ReferenceType::Observation, $number);
                foreach ($itemsBy[$observationId] ?? [] as $item) {
                    if ($item['withheld']) {
                        $withheld[$item['id']] = true;
                    } else {
                        $items[$item['number']] = (string) new Reference(ReferenceType::Evidence, $item['number']);
                    }
                }
            }
            ksort($observations);
            ksort($items);
            $out[$a->id] = ['observations' => array_values($observations), 'items' => array_values($items), 'withheld' => count($withheld)];
        }

        return $out;
    }
}
