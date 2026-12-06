<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\IndicatorCountsData;
use App\Data\IndicatorData;
use App\Data\IndicatorDetailData;
use App\Data\IndicatorLinkData;
use App\Data\IndicatorListData;
use App\Filters\FilterException;
use App\Findings\CitationTarget;
use App\Findings\FindingCitation;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraphLoader;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\ObservationPresenter;
use App\Records\Markings;
use App\Tags\Tags;
use App\Text\Markdown;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

final class IndicatorViews
{
    public function __construct(
        private readonly SupportGraphLoader $loader,
        private readonly Supporter $supporter,
        private readonly ObservationPresenter $citations,
        private readonly Tags $tags,
    ) {}

    /** @throws FilterException when `$filter` is not valid */
    public function list(Incident $incident, ?PatternType $type, ?Validity $validity, string $filter = ''): IndicatorListData
    {
        $query = Indicator::query()->where('incident_id', $incident->id);
        $all = (clone $query)->count();
        $expired = IndicatorFilters::expired(clone $query, true)->count();
        $query->when($type !== null, static fn ($q) => $q->where('indicators.pattern_type', $type))
            ->when($validity !== null, static fn ($q) => IndicatorFilters::expired($q, $validity === Validity::Expired));
        IndicatorFilters::registry()->apply($query, $filter);

        return new IndicatorListData(
            $this->summaries($incident, array_values($query->orderBy('position')->get()->all())),
            new IndicatorCountsData($all, $all - $expired, $expired),
        );
    }

    public function summary(Incident $incident, Indicator $indicator): IndicatorData
    {
        return $this->summaries($incident, [$indicator])[0];
    }

    public function detail(Incident $incident, Indicator $indicator, Principal $viewer): IndicatorDetailData
    {
        $citedBy = FindingCitation::query()->with('finding')->where('target_type', CitationTarget::Indicator)->where('target_id', $indicator->id)->get()
            ->map(static fn (FindingCitation $l): string => $l->finding->code)->unique()->sort()->values()->all();

        return new IndicatorDetailData(
            $this->summary($incident, $indicator),
            $this->citations->citations(ClaimType::Indicator, [$indicator->id], $viewer)[$indicator->id] ?? [],
            array_values($citedBy),
        );
    }

    /**
     * @param  list<Indicator>  $indicators
     * @return list<IndicatorData>
     */
    public function summaries(Incident $incident, array $indicators): array
    {
        if ($indicators === []) {
            return [];
        }
        EloquentCollection::make($indicators)->load('author');
        $ids = array_map(static fn (Indicator $i): string => $i->id, $indicators);
        $links = [];
        foreach (IndicatorLink::query()->with(['observation', 'reference'])->whereIn('indicator_id', $ids)->orderBy('created_at')->orderBy('id')->get() as $row) {
            $links[$row->indicator_id][] = $row->observation !== null
                ? new IndicatorLinkData($row->relation, $row->observation->code, $row->observation->kind->value, $row->observation->name, false)
                : ($row->reference !== null ? new IndicatorLinkData($row->relation, $row->reference->external_id ?? $row->reference->code, $row->reference->kind->value, $row->reference->name, true) : null);
        }
        $counts = Citation::query()->whereIn('claim_id', $ids)->where('claim_type', ClaimType::Indicator)
            ->selectRaw('claim_id, count(*) as n')->groupBy('claim_id')->pluck('n', 'claim_id');
        $graph = $this->loader->load($incident, []);
        $marks = Markings::of($indicators);
        $tags = $this->tags->forRecords($indicators);

        $rows = [];
        foreach ($indicators as $indicator) {
            $cited = $counts[$indicator->id] ?? 0;
            assert(is_numeric($cited));
            $rows[] = new IndicatorData(
                $indicator->code,
                $indicator->name,
                $indicator->description,
                Markdown::toHtml($indicator->description),
                $indicator->pattern_type,
                $indicator->pattern,
                $indicator->pattern_version,
                $indicator->valid_from->toIso8601ZuluString(),
                $indicator->valid_until?->toIso8601ZuluString(),
                $indicator->expired(),
                array_values(array_filter(array_map(IndicatorType::tryFrom(...), $indicator->indicator_types))),
                array_values(array_filter(array_map(Tactic::tryFrom(...), $indicator->kill_chain_phases))),
                array_values(array_filter($links[$indicator->id] ?? [])),
                $indicator->confidence,
                $indicator->review_state,
                $this->supporter->evaluate($graph, new Node(NodeKind::Indicator, $indicator->id))->state,
                (int) $cited,
                $indicator->author->username,
                $indicator->author->kind,
                $indicator->created_at->toIso8601ZuluString(),
                $indicator->updated_at->toIso8601ZuluString(),
                $indicator->version,
                $marks[$indicator->id]->tlp,
                $marks[$indicator->id]->pap,
                $marks[$indicator->id]->tlpInherited,
                $marks[$indicator->id]->papInherited,
                $tags[$indicator->id] ?? [],
            );
        }

        return $rows;
    }
}
