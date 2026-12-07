<?php

declare(strict_types=1);

namespace App\Findings;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Citations\Stance;
use App\Data\CitedByData;
use App\Data\FindingCitationData;
use App\Data\FindingCountsData;
use App\Data\FindingData;
use App\Data\FindingDetailData;
use App\Data\FindingListData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Filters\FilterException;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Problem;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportGraphLoader;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Confidence;
use App\Records\Markings;
use App\Records\ReviewState;
use App\Tags\Tags;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Findings as the API shows them. Restricted Evidence the reader is not named on shows its code only. */
final class FindingPresenter
{
    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly Tags $tags) {}

    /** @throws FilterException when `$text` is not a valid filter */
    public function list(Incident $incident, Principal $viewer, SupportFilter $filter, string $text = ''): FindingListData
    {
        $graph = $this->graph($incident, $viewer);
        $findings = Finding::query()->where('incident_id', $incident->id)->orderByDesc('position')->get()->all();
        $rows = $this->summaries($incident, array_values($findings), $graph);
        usort($rows, static fn (FindingData $a, FindingData $b): int => strcmp($b->updated_at, $a->updated_at));

        $count = static fn (SupportFilter $f): int => count(array_filter($rows, $f->matches(...)));
        $counts = new FindingCountsData(count($rows), $count(SupportFilter::Supported), $count(SupportFilter::Unsupported), $count(SupportFilter::Refuted), $count(SupportFilter::Cycle));

        $kept = array_values(array_filter($rows, $filter->matches(...)));
        if (trim($text) !== '') {
            $query = Finding::query()->where('incident_id', $incident->id);
            FindingFilters::registry(static fn (SupportFilter $f): array => array_values(array_map(
                static fn (FindingData $r): string => $r->code,
                array_filter($rows, $f->matches(...)),
            )))->apply($query, $text);
            $codes = array_flip(array_map(static fn (mixed $c): string => is_string($c) ? $c : '', $query->pluck('code')->all()));
            $kept = array_values(array_filter($kept, static fn (FindingData $r): bool => isset($codes[$r->code])));
        }

        return new FindingListData($kept, $counts, $text);
    }

    public function summary(Incident $incident, Finding $finding, Principal $viewer): FindingData
    {
        return $this->summaries($incident, [$finding], $this->graph($incident, $viewer))[0];
    }

    public function detail(Incident $incident, Finding $finding, Principal $viewer): FindingDetailData
    {
        $graph = $this->graph($incident, $viewer);
        $summary = $this->summaries($incident, [$finding], $graph)[0];
        $citedBy = [];
        foreach (FindingCitation::query()->where('target_type', CitationTarget::Finding)->where('target_id', $finding->id)->orderBy('created_at')->get() as $cite) {
            $key = (new Node(NodeKind::Finding, $cite->finding_id))->key();
            if (isset($graph->codes[$key])) {
                $citedBy[] = new CitedByData($graph->codes[$key], $graph->labels[$key] ?? '', $cite->stance);
            }
        }

        return FindingDetailData::fromSummary(
            $summary,
            $finding->created_at->toIso8601String(),
            $finding->narrative,
            $this->citations($finding, $graph, $viewer),
            $citedBy,
            $this->supporter->evaluate($graph, new Node(NodeKind::Finding, $finding->id)),
        );
    }

    public function citation(Incident $incident, Finding $finding, string $citationId, Principal $viewer): FindingCitationData
    {
        $found = array_values(array_filter($this->citations($finding, $this->graph($incident, $viewer), $viewer), static fn (FindingCitationData $c): bool => $c->id === $citationId));

        return $found[0] ?? throw new NotFoundHttpException('Citation not found');
    }

    private function graph(Incident $incident, Principal $viewer): SupportGraph
    {
        $ids = array_values(Evidence::query()->where('incident_id', $incident->id)->get(['id'])->map(static fn (Evidence $e): string => $e->id)->values()->all());

        return $this->loader->load($incident, EvidenceAccess::hiddenFrom($viewer, $ids));
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<FindingData>
     */
    private function summaries(Incident $incident, array $findings, SupportGraph $graph): array
    {
        $activity = $this->activity($incident, array_map(static fn (Finding $f): string => $f->id, $findings));
        $tags = $this->tags->forRecords($findings);
        $rows = [];
        foreach ($findings as $finding) {
            $support = $this->supporter->evaluate($graph, new Node(NodeKind::Finding, $finding->id));
            $kinds = array_values(array_unique(array_map(static fn ($p): Problem => $p->kind, $support->problems), SORT_REGULAR));
            usort($kinds, static fn (Problem $a, Problem $b): int => array_search($a, Problem::cases(), true) <=> array_search($b, Problem::cases(), true));
            $rows[] = new FindingData(
                $finding->code,
                $finding->statement,
                $finding->confidence,
                Confidence::label($finding->confidence),
                $support->state,
                $support->supported,
                $kinds,
                $support->problems[0]->detail ?? null,
                $finding->author->username,
                $finding->author->kind,
                $finding->review_state,
                ($activity[$finding->id] ?? $finding->created_at)->toIso8601String(),
                $finding->version,
                Markings::tlp($finding, $incident),
                Markings::pap($finding, $incident),
                $finding->tlp === null,
                $finding->pap === null,
                $tags[$finding->id] ?? [],
                Tags::highlight($tags[$finding->id] ?? []),
            );
        }

        return $rows;
    }

    /**
     * When each Finding or its Citations last changed, from the audit log.
     *
     * @param  list<string>  $ids
     * @return array<string, CarbonImmutable>
     */
    private function activity(Incident $incident, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('audit_log')->where('incident_id', $incident->id)->where(static function (Builder $q) use ($ids): void {
            $q->where(static fn (Builder $w) => $w->where('entity_type', 'findings')->whereIn('entity_id', $ids))
                ->orWhereIn('entity_type', ['finding_citations', 'citations']);
        })->selectRaw("case entity_type when 'findings' then entity_id::text when 'finding_citations' then coalesce(after, before)->>'finding_id' else case when coalesce(after, before)->>'claim_type' = 'finding' then coalesce(after, before)->>'claim_id' end end as owner")
            ->selectRaw('max(occurred_at) as at')->groupBy('owner')->get();

        $latest = [];
        foreach ($rows as $row) {
            if (is_string($row->owner) && is_string($row->at) && in_array($row->owner, $ids, true)) {
                $latest[$row->owner] = CarbonImmutable::parse($row->at);
            }
        }

        return $latest;
    }

    /** @return list<FindingCitationData> oldest first */
    private function citations(Finding $finding, SupportGraph $graph, Principal $viewer): array
    {
        $rows = [];
        $citations = Citation::query()->with(['evidence', 'author'])->on(ClaimType::Finding, $finding->id)->get();
        $hidden = EvidenceAccess::hiddenFrom($viewer, array_values(array_unique(array_map(static fn (Citation $c): string => $c->evidence_id, $citations->all()))));
        foreach ($citations as $citation) {
            $restricted = in_array($citation->evidence_id, $hidden, true);
            $rows[] = [$citation->created_at, $citation->id, new FindingCitationData(
                $citation->id,
                $citation->evidence->code,
                NodeKind::Evidence,
                $citation->stance,
                $restricted ? '' : $citation->evidence->title,
                $restricted ? 'Restricted Evidence' : ($citation->evidence->filename ?? ''),
                $restricted ? '' : $citation->locator,
                $restricted ? '' : $citation->excerpt,
                $citation->evidence->sha256,
                $restricted,
                $citation->author->username,
                $citation->created_at->toIso8601String(),
                ReviewState::Accepted,
                $citation->author->username,
                $citation->author->kind,
                $citation->version,
            )];
        }

        $cites = FindingCitation::query()->with('author')->where('finding_id', $finding->id)->get();
        foreach ($cites as $cite) {
            $target = new Node($cite->target_type->nodeKind(), $cite->target_id);
            if (! isset($graph->codes[$target->key()])) {
                continue;
            }
            [$author, $authorKind] = $graph->authors[$target->key()] ?? [$cite->author->username, PrincipalKind::Human];
            $rows[] = [$cite->created_at, $cite->id, new FindingCitationData(
                $cite->id,
                $graph->codes[$target->key()],
                $target->kind,
                $cite->stance,
                $graph->labels[$target->key()] ?? '',
                $this->note($graph, $target),
                $cite->locator,
                $cite->excerpt,
                null,
                false,
                $cite->author->username,
                $cite->created_at->toIso8601String(),
                $graph->state($target),
                $author,
                $authorKind,
                $cite->version,
            )];
        }

        usort($rows, static fn (array $a, array $b): int => [$a[0]->getTimestamp(), $a[1]] <=> [$b[0]->getTimestamp(), $b[1]]);

        return array_map(static fn (array $row): FindingCitationData => $row[2], $rows);
    }

    private function note(SupportGraph $graph, Node $target): string
    {
        if ($target->kind === NodeKind::Finding) {
            return 'Finding · '.$this->supporter->evaluate($graph, $target)->state->value;
        }
        $cited = array_map(
            static fn ($l): string => $graph->code($l->target),
            array_values(array_filter($graph->citationsOf($target), static fn ($l): bool => $l->target->kind === NodeKind::Evidence && $l->stance === Stance::Supports)),
        );

        return $cited === [] ? 'cites no Evidence' : 'cites '.implode(', ', $cited);
    }
}
