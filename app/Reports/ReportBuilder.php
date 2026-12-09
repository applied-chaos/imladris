<?php

declare(strict_types=1);

namespace App\Reports;

use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Assertions\AssertionType;
use App\Assertions\SubjectKind;
use App\Data\AssertionData;
use App\Data\ReportConclusionData;
use App\Data\ReportCountsData;
use App\Data\ReportData;
use App\Data\ReportIncidentData;
use App\Data\ReportLimitationData;
use App\Data\ReportVulnerabilityData;
use App\Data\ReportVulnerabilityReadingData;
use App\Estate\StateValue;
use App\Evidence\Sensitivity;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Retraction;
use App\References\Reference;
use App\References\ReferenceType;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use App\Reviews\SupportChain;
use App\Vulnerabilities\VulnerabilityDimension;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds the report of an Incident as of an instant, from `AssertionPresenter` (so Revision in force, confidence, Disposition, review
 * status, support changes and Independent Support are the ones the rest of the system shows). Nothing here depends on who asks:
 * only references, statements and derived judgements go in, so a Published Report can be read by every holder of `report.read`.
 * Make one per request.
 */
final readonly class ReportBuilder
{
    private function __construct(private AssertionPresenter $assertions) {}

    public static function for(Principal $viewer): self
    {
        return new self(AssertionPresenter::for($viewer));
    }

    public function build(Incident $incident, CarbonImmutable $asOf): ReportData
    {
        $heads = Assertion::query()->with('incident')->where('incident_id', $incident->id)->orderBy('reference_number')->get();
        $all = $this->assertions->assertions($heads, $asOf);

        $accepted = array_values(array_filter($all, self::concluded(...)));
        $evidence = $this->evidence($accepted, $asOf);

        $conclusions = array_map(fn (AssertionData $a): ReportConclusionData => $this->conclusion($a, $evidence[$a->id] ?? ['observations' => [], 'items' => [], 'restricted' => 0]), $accepted);

        $limitations = [];
        foreach ($all as $a) {
            array_push($limitations, ...$this->limitations($a));
        }

        return new ReportData(
            new ReportIncidentData($incident->reference, $incident->title),
            $asOf->toIso8601ZuluString('microsecond'),
            $this->counts($all),
            $conclusions,
            $this->vulnerabilities($accepted),
            $limitations,
        );
    }

    /**
     * Vulnerability Instances as their State Assertions leave them: the same rule as the Estate overview (current is accepted and
     * reviewed, the latest Review winning), read from the Assertions already in hand so nothing here depends on the reader.
     *
     * @param  list<AssertionData>  $accepted
     * @return list<ReportVulnerabilityData>
     */
    private function vulnerabilities(array $accepted): array
    {
        /** @var array<string, array{name: string, number: int, best: array<string, array{AssertionData, VulnerabilityDimension, StateValue}>}> $byInstance */
        $byInstance = [];
        foreach ($accepted as $a) {
            $subject = $a->revision->subject;
            $dimension = VulnerabilityDimension::tryFrom(is_string($a->revision->details['dimension'] ?? null) ? $a->revision->details['dimension'] : '');
            $value = StateValue::tryFrom(is_string($a->revision->details['value'] ?? null) ? $a->revision->details['value'] : '');
            if ($a->revision->type !== AssertionType::VulnerabilityState || $a->review_status !== ReviewStatus::Reviewed || $subject === null || $subject->kind !== SubjectKind::VulnerabilityInstance || $dimension === null || $value === null) {
                continue;
            }
            $byInstance[$subject->reference] ??= ['name' => $subject->name, 'number' => (int) substr($subject->reference, 4), 'best' => []];
            $held = $byInstance[$subject->reference]['best'][$dimension->value] ?? null;
            if ($held === null || [$a->review?->recorded_at, $a->reference] > [$held[0]->review?->recorded_at, $held[0]->reference]) {
                $byInstance[$subject->reference]['best'][$dimension->value] = [$a, $dimension, $value];
            }
        }
        uasort($byInstance, static fn (array $x, array $y): int => $x['number'] <=> $y['number']);

        $rows = [];
        foreach ($byInstance as $reference => $instance) {
            $readings = [];
            foreach (VulnerabilityDimension::cases() as $dimension) {
                $held = $instance['best'][$dimension->value] ?? null;
                $held === null || $readings[] = new ReportVulnerabilityReadingData($dimension, $held[2], $held[0]->reference);
            }
            $rows[] = new ReportVulnerabilityData($reference, $instance['name'], $readings);
        }

        return $rows;
    }

    /** @param  list<AssertionData>  $all */
    private function counts(array $all): ReportCountsData
    {
        $by = fn (Disposition $d): int => count(array_filter($all, static fn (AssertionData $a): bool => $a->disposition === $d));
        $stale = count(array_filter($all, static fn (AssertionData $a): bool => self::staleAndMaterial($a)));

        return new ReportCountsData($by(Disposition::Accepted), $by(Disposition::Disputed), $by(Disposition::Proposed), $by(Disposition::Refuted), $by(Disposition::Superseded), $by(Disposition::Withdrawn), $stale);
    }

    /** Accepted on the Revision it shows: a Review of an earlier Revision does not vouch for the current text (ReviewState::holds). */
    private static function concluded(AssertionData $a): bool
    {
        return $a->disposition === Disposition::Accepted && $a->review !== null && $a->review->revision_id === $a->revision->id;
    }

    /** Stale only matters for an Assertion a reader might still rely on or weigh: accepted or disputed. */
    private static function staleAndMaterial(AssertionData $a): bool
    {
        return $a->review_status === ReviewStatus::Stale && ($a->disposition === Disposition::Accepted || $a->disposition === Disposition::Disputed);
    }

    /**
     * @param  array{observations: list<string>, items: list<string>, restricted: int}  $evidence
     */
    private function conclusion(AssertionData $a, array $evidence): ReportConclusionData
    {
        $revision = $a->revision;

        return new ReportConclusionData(
            $a->reference,
            $revision->type,
            $revision->statement,
            $revision->number,
            $revision->occurred,
            $revision->subject,
            $revision->object,
            $revision->mitre_techniques,
            $a->assessment?->confidence,
            $a->review_status,
            $a->review?->reviewed_by,
            $a->review?->recorded_at,
            $a->independent_support,
            $evidence['observations'],
            $evidence['items'],
            $evidence['restricted'],
        );
    }

    /** @return list<ReportLimitationData> */
    private function limitations(AssertionData $a): array
    {
        $statement = $a->revision->statement;
        $found = [];
        if ($a->disposition === Disposition::Proposed) {
            $found[] = new ReportLimitationData(ReportLimitationKind::Unreviewed, $a->reference, $statement, $a->hypothesis ? 'No Reviewer has judged it, and nothing supports it yet (a hypothesis).' : 'No Reviewer has judged it.');
        }
        if ($a->disposition === Disposition::Disputed) {
            $found[] = new ReportLimitationData(ReportLimitationKind::Disputed, $a->reference, $statement, 'A Reviewer disputed it: '.($a->review === null ? '' : $a->review->rationale));
        }
        if (self::staleAndMaterial($a)) {
            $found[] = new ReportLimitationData(ReportLimitationKind::Stale, $a->reference, $statement, $this->staleDetail($a));
        }
        if ($a->disposition === Disposition::Accepted && $a->independent_support->single_source) {
            $found[] = new ReportLimitationData(ReportLimitationKind::SingleSource, $a->reference, $statement, 'High confidence rests on one Evidence Object or fewer.');
        }

        return $found;
    }

    private function staleDetail(AssertionData $a): string
    {
        $review = $a->review;
        if ($review !== null && $review->revision_id !== $a->revision->id) {
            return "Reviewed at Revision {$review->revision_number}; Revision {$a->revision->number} has not been reviewed.";
        }
        $changes = array_values(array_filter($a->support_changes, static fn ($c): bool => $c->after_review));

        return 'Support changed after the Review: '.implode('; ', array_map(static fn ($c): string => "{$c->kind->value} {$c->reference}", $changes)).'.';
    }

    /**
     * Supporting Observations (retractions as of `$asOf` excluded) and the Evidence Items under them for each Assertion.
     *
     * @param  list<AssertionData>  $accepted
     * @return array<string, array{observations: list<string>, items: list<string>, restricted: int}> by Assertion id
     */
    private function evidence(array $accepted, CarbonImmutable $asOf): array
    {
        if ($accepted === []) {
            return [];
        }
        $chains = SupportChain::walk(array_map(static fn (AssertionData $a): string => $a->revision->id, $accepted));
        $observationIds = [];
        foreach ($chains as $chain) {
            foreach ($chain->supportingObservationIds() as $id) {
                $observationIds[$id] = true;
            }
        }
        $ids = array_keys($observationIds);
        $retracted = Retraction::query()->whereIn('observation_id', $ids)->where('retracted_at', '<=', $asOf)->pluck('observation_id')->flip()->all();

        /** @var array<string, int> $references */
        $references = DB::table('observations')->whereIn('id', $ids)->pluck('reference_number', 'id')->map(static fn (mixed $n): int => is_int($n) ? $n : 0)->all();
        /** @var array<string, list<array{id: string, number: int, restricted: bool}>> $itemsBy */
        $itemsBy = [];
        $rows = DB::table('observation_evidence as oe')->join('evidence_items as i', 'i.id', '=', 'oe.evidence_item_id')
            ->whereIn('oe.observation_id', $ids)->select('oe.observation_id', 'i.id', 'i.reference_number', 'i.sensitivity')->get();
        foreach ($rows as $row) {
            assert(is_string($row->observation_id) && is_string($row->id) && is_int($row->reference_number));
            $itemsBy[$row->observation_id][] = ['id' => $row->id, 'number' => $row->reference_number, 'restricted' => $row->sensitivity === Sensitivity::Restricted->value];
        }

        $out = [];
        foreach ($accepted as $a) {
            $observations = [];
            $items = [];
            $restricted = [];
            foreach ($chains[$a->revision->id]->supportingObservationIds() as $observationId) {
                if (isset($retracted[$observationId])) {
                    continue;
                }
                $number = $references[$observationId] ?? 0;
                $observations[$number] = (string) new Reference(ReferenceType::Observation, $number);
                foreach ($itemsBy[$observationId] ?? [] as $item) {
                    if ($item['restricted']) {
                        $restricted[$item['id']] = true;
                    } else {
                        $items[$item['number']] = (string) new Reference(ReferenceType::Evidence, $item['number']);
                    }
                }
            }
            ksort($observations);
            ksort($items);
            $out[$a->id] = ['observations' => array_values($observations), 'items' => array_values($items), 'restricted' => count($restricted)];
        }

        return $out;
    }
}
