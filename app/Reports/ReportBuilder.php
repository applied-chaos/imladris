<?php

declare(strict_types=1);

namespace App\Reports;

use App\Actions\ActionFilters;
use App\Actions\ActionStatus;
use App\Actions\CourseOfAction;
use App\Actions\CourseOfActionViews;
use App\Citations\Stance;
use App\Data\ActionTargetData;
use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\ReportActionData;
use App\Data\ReportCitedExcludedData;
use App\Data\ReportContentData;
use App\Data\ReportEligibleItemData;
use App\Data\ReportEligibleSectionData;
use App\Data\ReportFootnoteData;
use App\Data\ReportIndicatorData;
use App\Data\ReportOmittedData;
use App\Data\ReportQuickSelectData;
use App\Data\ReportSelectionData;
use App\Data\ReportSelectionPreviewData;
use App\Data\ReportStatementData;
use App\Data\TagData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Exports\ExportCeiling;
use App\Filters\FilterException;
use App\Findings\Finding;
use App\Findings\FindingFilters;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportGraphLoader;
use App\Findings\Support\SupportState;
use App\Findings\SupportFilter;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Indicators\IndicatorFilters;
use App\Indicators\IndicatorLink;
use App\Indicators\IndicatorRelation;
use App\Observations\Observation;
use App\Records\Markings;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Reports\Selection\EventsLayout;
use App\Reports\Selection\EventsMode;
use App\Reports\Selection\QuickSelectKind;
use App\Reports\Selection\ReportSection;
use App\Reports\Selection\ReportSelection;
use App\Review\ReviewKind;
use App\Stix\Run;
use App\Tags\Tags;
use App\Timeline\Event;
use App\Timeline\SavedFilter;
use App\Timeline\Timeline;
use App\Timeline\TimelineFilter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The content of an Incident Report: accepted, Supported Findings and Events, footnoted to their Citations; the rest is
 * counted. Restricted Evidence and Evidence above the Export Ceiling are never footnoted (ADR 0023).
 */
final class ReportBuilder
{
    /** @var list<ReportFootnoteData> */
    private array $footnotes = [];

    /** @var array<string, int> */
    private array $numbers = [];

    /** @var array<string, Evidence> */
    private array $evidence = [];

    /** @var list<string> */
    private array $restricted = [];

    private ExportCeiling $ceiling;

    /** @var array<string, Evidence> the Evidence that may be footnoted, by id */
    private array $citable = [];

    /** @var array<string, Tlp> explicit TLP of every claim record, by node key; the rest follow the Incident default */
    private array $claimTlp = [];

    /** @var array<string, true> codes of cited records left out, once each */
    private array $withheld = [];

    private ReportSelection $selection;

    /** @var array<string, list<array{string, string, bool}>> */
    private array $eligible = [];

    /** @var array<string, true> */
    private array $excluded = [];

    /** @var array<string, array<string, true>> */
    private array $cited = [];

    private EventsMode $eventsMode = EventsMode::All;

    private EventsLayout $layout = EventsLayout::Table;

    private ?Incident $incident = null;

    /** @var array<string, Record> eligible records by code, for Tag quick-selects */
    private array $records = [];

    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly Timeline $timeline, private readonly CourseOfActionViews $actionViews, private readonly Tags $tags) {}

    /**
     * @param  Tlp|null  $limit  the Export Ceiling; the Incident default when null
     *
     * @throws ValidationException when the selection names a code that is not eligible
     */
    public function build(Incident $incident, ?Tlp $limit = null, ?ReportSelection $selection = null): ReportContentData
    {
        $this->selection = $selection ?? new ReportSelection;
        $this->eligible = [];
        $this->cited = [];
        $this->eventsMode = EventsMode::All;
        $this->layout = $this->selection->layout ?? EventsLayout::Table;
        $this->incident = $incident;
        $this->records = [];
        $this->excluded = array_fill_keys($this->selection->exclude ?? [], true);
        $this->footnotes = [];
        $this->numbers = [];
        $this->evidence = [];
        $this->withheld = [];
        $this->claimTlp = [];
        $this->ceiling = new ExportCeiling($incident, $limit ?? $incident->default_tlp);
        foreach (ReviewKind::cases() as $kind) {
            foreach ($kind->model()::query()->where('incident_id', $incident->id)->whereNotNull('tlp')->get() as $record) {
                assert($record->tlp !== null);
                $this->claimTlp[(new Node($kind->nodeKind(), $record->id))->key()] = $record->tlp;
            }
        }
        foreach (Evidence::query()->where('incident_id', $incident->id)->get() as $item) {
            $this->evidence[$item->id] = $item;
        }
        $this->restricted = array_keys(EvidenceAccess::named(array_keys($this->evidence)));
        $this->citable = $this->ceiling->evidence(array_keys($this->evidence));
        $graph = $this->loader->load($incident, $this->restricted);
        $strictest = null;

        $findings = [];
        $summaryNotes = [];
        $omitted = ['findings_not_supported' => 0, 'findings_refuted' => 0, 'findings_unreviewed' => 0, 'events_not_supported' => 0, 'events_unreviewed' => 0, 'above_ceiling' => 0, 'citations_withheld' => 0, 'actions_not_supported' => 0, 'actions_abandoned' => 0, 'actions_unreviewed' => 0, 'indicators_not_supported' => 0, 'indicators_unreviewed' => 0, 'excluded_by_selection' => 0];
        foreach (Finding::query()->where('incident_id', $incident->id)->orderBy('code')->get() as $finding) {
            if ($finding->review_state !== ReviewState::Accepted) {
                $finding->review_state === ReviewState::Proposed && $omitted['findings_unreviewed']++;

                continue;
            }
            $node = new Node(NodeKind::Finding, $finding->id);
            $support = $this->supporter->evaluate($graph, $node)->state;
            if ($support !== SupportState::Supported) {
                $omitted[$support === SupportState::Refuted ? 'findings_refuted' : 'findings_not_supported']++;

                continue;
            }
            if (! $this->ceiling->admits($finding)) {
                $omitted['above_ceiling']++;

                continue;
            }
            if (! $this->take(ReportSection::Findings, $finding->code, $finding->statement, record: $finding)) {
                $omitted['excluded_by_selection']++;

                continue;
            }
            $notes = $this->footnoteNumbersIncludingSupport($graph, $node, []);
            array_push($summaryNotes, ...$notes);
            $findings[] = new ReportStatementData($finding->code, $finding->statement, $finding->narrative, null, $finding->confidence, $notes, $finding->statement);
            $strictest = $this->stricter($strictest, $finding, $incident);
        }
        $findings = $this->inFindingOrder($findings);

        $events = [];
        $models = Event::query()->where('incident_id', $incident->id)->get()->keyBy('code');
        $omitted['events_unreviewed'] = $models->filter(static fn (Event $e): bool => ! $e->isStatusChange() && $e->review_state === ReviewState::Proposed)->count();
        $eligible = [];
        foreach ($this->timeline->matching($incident, new TimelineFilter(reviewStates: [ReviewState::Accepted]))['events'] as $view) {
            $event = $models->get($view->code);
            if ($event === null) {
                continue;
            }
            $node = new Node(NodeKind::Event, $event->id);
            if (! $event->isStatusChange() && $this->supporter->evaluate($graph, $node)->state !== SupportState::Supported) {
                $omitted['events_not_supported']++;

                continue;
            }
            if (! $this->ceiling->admits($event)) {
                $omitted['above_ceiling']++;

                continue;
            }
            $eligible[] = $view;
        }
        $eligible = $this->selectEvents($eligible, $models, $omitted);
        foreach ($this->timeline->withholdReferences($eligible, $this->ceiling)['events'] as $view) {
            $event = $models->get($view->code);
            assert($event !== null);
            $node = new Node(NodeKind::Event, $event->id);
            $hosts = implode(', ', array_map(static fn (ObservationRefData $h): string => $h->name, $view->hosts));
            $notes = $event->isStatusChange() ? [$this->auditNote($event, $view)] : $this->footnoteNumbersIncludingSupport($graph, $node, []);
            $events[] = new ReportStatementData($event->code, $event->title, $event->description, $view->time, null, $notes, $event->title, $hosts === '' ? '' : "Hosts: {$hosts}", $view->category);
            $strictest = $this->stricter($strictest, $event, $incident);
        }

        [$taken, $outstanding] = $this->actions($incident, $graph, $omitted, $strictest);

        $indicators = $this->indicators($incident, $graph, $omitted, $strictest);

        $omitted['citations_withheld'] = count($this->withheld);
        $selectionData = $this->settleSelection(array_map(static fn (ReportStatementData $f): string => $f->code, $findings));

        return new ReportContentData(
            $incident->code,
            $incident->title,
            $incident->status,
            $incident->summary,
            $strictest ?? ($incident->default_tlp->rank() < $this->ceiling->limit->rank() ? $incident->default_tlp : $this->ceiling->limit),
            $this->ceiling->limit,
            $findings,
            $events,
            new ReportOmittedData(...$omitted),
            $this->footnotes,
            array_values(array_unique($summaryNotes)),
            $taken,
            $outstanding,
            $indicators,
            $selectionData,
        );
    }

    public function preview(): ReportSelectionPreviewData
    {
        $sections = [];
        $tags = $this->tags->forRecords(array_values($this->records));
        foreach (ReportSection::cases() as $section) {
            $rows = $this->eligible[$section->value] ?? [];
            if ($section === ReportSection::Findings) {
                $rows = $this->inEligibleOrder($rows);
            }
            $items = array_map(fn (array $i): ReportEligibleItemData => new ReportEligibleItemData($i[0], $i[1], ! isset($this->excluded[$i[0]]), $i[2]), $rows);
            $sections[] = new ReportEligibleSectionData($section, $section->label(), $items, $this->quickSelects($section, array_map(static fn (array $i): string => $i[0], $rows), $tags));
        }
        $events = $this->eligible[ReportSection::Events->value] ?? [];
        $selected = count(array_filter($events, fn (array $i): bool => ! isset($this->excluded[$i[0]])));

        return new ReportSelectionPreviewData($sections, $this->eventsMode, count($events), count(array_filter($events, static fn (array $i): bool => $i[2])), $selected, $this->citedButExcluded(), $this->layout);
    }

    /**
     * Tag and saved-filter sets over the section's eligible codes, empty ones left out.
     *
     * @param  list<string>  $codes
     * @param  array<string, list<TagData>>  $tags  by record id
     * @return list<ReportQuickSelectData>
     */
    private function quickSelects(ReportSection $section, array $codes, array $tags): array
    {
        if ($codes === [] || $this->incident === null) {
            return [];
        }
        $inSection = array_flip($codes);
        $byTag = [];
        foreach ($codes as $code) {
            $record = $this->records[$code] ?? null;
            foreach ($record === null ? [] : ($tags[$record->id] ?? []) as $tag) {
                $byTag[$tag->name][] = $code;
            }
        }
        ksort($byTag);
        $out = array_map(static fn (string $name, array $c): ReportQuickSelectData => new ReportQuickSelectData(QuickSelectKind::Tag, $name, $c), array_keys($byTag), array_values($byTag));
        foreach (SavedFilter::query()->where('incident_id', $this->incident->id)->where('list', $section->filterList()->value)->orderByRaw('lower(name)')->get() as $saved) {
            $matched = array_values(array_filter($this->filterCodes($this->incident, $saved, $section, $codes), static fn (string $c): bool => isset($inSection[$c])));
            $matched === [] || $out[] = new ReportQuickSelectData(QuickSelectKind::SavedFilter, $saved->name, $matched);
        }

        return $out;
    }

    /**
     * @param  list<string>  $eligibleCodes
     * @return list<string>
     */
    private function filterCodes(Incident $incident, SavedFilter $saved, ReportSection $section, array $eligibleCodes): array
    {
        try {
            if ($section === ReportSection::Events) {
                return array_map(static fn (EventData $e): string => $e->code, $this->timeline->matching($incident, TimelineFilter::fromInput($saved->filters ?? []))['events']);
            }
            $query = match ($section) {
                ReportSection::Findings => Finding::query(),
                ReportSection::Indicators => Indicator::query(),
                default => CourseOfAction::query(),
            };
            $query->where('incident_id', $incident->id);
            $registry = match ($section) {
                ReportSection::Findings => FindingFilters::registry(static fn (SupportFilter $f): array => in_array($f, [SupportFilter::All, SupportFilter::Supported], true) ? $eligibleCodes : []),
                ReportSection::Indicators => IndicatorFilters::registry(),
                default => ActionFilters::registry(),
            };
            $registry->apply($query, $saved->query ?? '');

            return array_values(array_filter(array_map(static fn (mixed $c): string => is_string($c) ? $c : '', $query->pluck('code')->all()), static fn (string $c): bool => $c !== ''));
        } catch (FilterException) {
            return [];
        }
    }

    /**
     * @param  list<ReportStatementData>  $findings
     * @return list<ReportStatementData>
     */
    private function inFindingOrder(array $findings): array
    {
        $rank = array_flip($this->selection->findingOrder ?? []);
        usort($findings, static fn (ReportStatementData $a, ReportStatementData $b): int => ($rank[$a->code] ?? PHP_INT_MAX) <=> ($rank[$b->code] ?? PHP_INT_MAX));

        return $findings;
    }

    /**
     * @param  list<array{string, string, bool}>  $rows
     * @return list<array{string, string, bool}>
     */
    private function inEligibleOrder(array $rows): array
    {
        $rank = array_flip($this->selection->findingOrder ?? []);
        usort($rows, static fn (array $a, array $b): int => ($rank[$a[0]] ?? PHP_INT_MAX) <=> ($rank[$b[0]] ?? PHP_INT_MAX));

        return $rows;
    }

    private function take(ReportSection $section, string $code, string $label, bool $highlighted = false, ?Record $record = null): bool
    {
        $this->eligible[$section->value][] = [$code, $label, $highlighted];
        $record === null || $this->records[$code] = $record;

        return ! isset($this->excluded[$code]);
    }

    /**
     * @param  list<EventData>  $views
     * @param  Collection<string, Event>  $models
     * @param  array<string, int>  $omitted
     * @return list<EventData>
     */
    private function selectEvents(array $views, $models, array &$omitted): array
    {
        $byId = [];
        foreach ($views as $view) {
            $event = $models->get($view->code);
            $event === null || $byId[$event->id] = $event;
        }
        $tags = $this->tags->forRecords(array_values($byId));
        $highlighted = [];
        foreach ($byId as $id => $event) {
            array_any($tags[$id] ?? [], static fn ($t): bool => $t->color !== null) && $highlighted[$event->code] = true;
        }
        $this->eventsMode = $highlighted === [] ? EventsMode::All : ($this->selection->events ?? EventsMode::Highlighted);
        $kept = [];
        foreach ($views as $view) {
            $isHighlighted = isset($highlighted[$view->code]);
            $this->eligible[ReportSection::Events->value][] = [$view->code, $view->description, $isHighlighted];
            $model = $models->get($view->code);
            $model === null || $this->records[$view->code] = $model;
            if ($this->eventsMode === EventsMode::Highlighted && ! $isHighlighted) {
                $this->excluded[$view->code] = true;
            }
            if (isset($this->excluded[$view->code])) {
                $omitted['excluded_by_selection']++;

                continue;
            }
            $kept[] = $view;
        }

        return $kept;
    }

    /**
     * @param  list<string>  $printed  the included Findings in print order
     *
     * @throws ValidationException
     */
    private function settleSelection(array $printed): ReportSelectionData
    {
        $known = [];
        foreach ($this->eligible as $items) {
            foreach ($items as $item) {
                $known[$item[0]] = true;
            }
        }
        $chosen = $this->selection->exclude ?? [];
        $unknown = array_values(array_filter($chosen, static fn (string $c): bool => ! isset($known[$c])));
        if ($unknown !== [] && ! $this->selection->lenient) {
            throw ValidationException::withMessages(['exclude' => ['Not eligible for this Report (accepted, Supported and within the ceiling): '.implode(', ', $unknown)]]);
        }
        $excluded = array_values(array_filter(array_keys($this->excluded), static fn (string $c): bool => isset($known[$c])));
        sort($excluded);
        $chosen = array_values(array_unique(array_filter($chosen, static fn (string $c): bool => isset($known[$c]))));
        sort($chosen);

        $order = $this->selection->findingOrder ?? [];
        $badOrder = array_values(array_filter($order, fn (string $c): bool => ! in_array($c, array_column($this->eligible[ReportSection::Findings->value] ?? [], 0), true)));
        if ($badOrder !== [] && ! $this->selection->lenient) {
            throw ValidationException::withMessages(['finding_order' => ['Not an eligible Finding: '.implode(', ', $badOrder)]]);
        }

        return new ReportSelectionData($this->eventsMode, $excluded, $chosen, $this->citedButExcluded(), $this->layout, $printed);
    }

    /** @return list<ReportCitedExcludedData> */
    private function citedButExcluded(): array
    {
        $out = [];
        foreach ($this->cited as $code => $by) {
            if (isset($this->excluded[$code])) {
                $citedBy = array_keys($by);
                sort($citedBy);
                $out[] = new ReportCitedExcludedData($code, $citedBy);
            }
        }
        usort($out, static fn (ReportCitedExcludedData $a, ReportCitedExcludedData $b): int => strcmp($a->code, $b->code));

        return $out;
    }

    /**
     * Left out too when a `based-on` Observation is above the ceiling, as in the STIX export (its pattern embeds the values).
     *
     * @param  array<string, int>  $omitted
     * @return list<ReportIndicatorData>
     */
    private function indicators(Incident $incident, SupportGraph $graph, array &$omitted, ?Tlp &$strictest): array
    {
        $out = [];
        foreach (Indicator::query()->with('links.observation')->where('incident_id', $incident->id)->orderBy('code')->get() as $indicator) {
            if ($indicator->review_state !== ReviewState::Accepted) {
                $indicator->review_state === ReviewState::Proposed && $omitted['indicators_unreviewed']++;

                continue;
            }
            $node = new Node(NodeKind::Indicator, $indicator->id);
            if ($this->supporter->evaluate($graph, $node)->state !== SupportState::Supported) {
                $omitted['indicators_not_supported']++;

                continue;
            }
            $based = $indicator->links->filter(static fn (IndicatorLink $l): bool => $l->relation === IndicatorRelation::BasedOn && $l->observation !== null);
            if (! $this->ceiling->admits($indicator) || $based->contains(fn (IndicatorLink $l): bool => $l->observation !== null && ! $this->ceiling->admits($l->observation))) {
                $omitted['above_ceiling']++;

                continue;
            }
            if (! $this->take(ReportSection::Indicators, $indicator->code, $indicator->name, record: $indicator)) {
                $omitted['excluded_by_selection']++;

                continue;
            }
            $out[] = new ReportIndicatorData($indicator->code, $indicator->name, $indicator->pattern_type, $indicator->pattern, Run::time($indicator->valid_from),
                $indicator->valid_until === null ? null : Run::time($indicator->valid_until), $indicator->indicator_types, $indicator->confidence,
                $this->footnoteNumbersIncludingSupport($graph, $node, []));
            $strictest = $this->stricter($strictest, $indicator, $incident);
        }

        return $out;
    }

    /**
     * Done actions need to be accepted and Supported and are footnoted like Findings; planned and in progress ones are
     * listed as plans without footnotes (ADR 0032). Observation targets above the ceiling are dropped from the list.
     *
     * @param  array<string, int>  $omitted
     * @return array{list<ReportActionData>, list<ReportActionData>}
     */
    private function actions(Incident $incident, SupportGraph $graph, array &$omitted, ?Tlp &$strictest): array
    {
        $taken = [];
        $outstanding = [];
        $actions = CourseOfAction::query()->where('incident_id', $incident->id)->orderBy('code')->get();
        $views = [];
        foreach ($this->actionViews->summaries($incident, array_values($actions->all())) as $view) {
            $views[$view->code] = $view;
        }
        foreach ($actions as $action) {
            if ($action->review_state !== ReviewState::Accepted) {
                $action->review_state === ReviewState::Proposed && $omitted['actions_unreviewed']++;

                continue;
            }
            if ($action->status === ActionStatus::Abandoned) {
                $omitted['actions_abandoned']++;

                continue;
            }
            $node = new Node(NodeKind::CourseOfAction, $action->id);
            $done = $action->status === ActionStatus::Done;
            if ($done && $this->supporter->evaluate($graph, $node)->state !== SupportState::Supported) {
                $omitted['actions_not_supported']++;

                continue;
            }
            if (! $this->ceiling->admits($action)) {
                $omitted['above_ceiling']++;

                continue;
            }
            $section = $done ? ReportSection::ActionsTaken : ReportSection::OutstandingActions;
            if (! $this->take($section, $action->code, $action->name, record: $action)) {
                $omitted['excluded_by_selection']++;

                continue;
            }
            $view = $views[$action->code];
            $hidden = Observation::query()->whereIn('code', array_map(static fn (ActionTargetData $t): string => $t->code, array_filter($view->targets, static fn (ActionTargetData $t): bool => ! $t->reference)))
                ->where('incident_id', $incident->id)->get()->reject(fn (Observation $o): bool => $this->ceiling->admits($o))->pluck('code')->all();
            $targets = array_values(array_filter($view->targets, static fn (ActionTargetData $t): bool => $t->reference || ! in_array($t->code, $hidden, true)));
            $row = new ReportActionData($action->code, $action->name, $action->description, $action->status, $targets, $view->owner, $view->due, $view->done_at, $action->confidence,
                $done ? $this->footnoteNumbersIncludingSupport($graph, $node, []) : []);
            $done ? $taken[] = $row : $outstanding[] = $row;
            $strictest = $this->stricter($strictest, $action, $incident);
        }

        return [$taken, $outstanding];
    }

    /**
     * @param  list<string>  $seen
     * @return list<int>
     */
    private function footnoteNumbersIncludingSupport(SupportGraph $graph, Node $claim, array $seen): array
    {
        $numbers = [];
        $via = $graph->code($claim);
        foreach ($graph->citationsOf($claim) as $cite) {
            $target = $cite->target;
            if ($target->kind === NodeKind::Evidence) {
                $note = $this->evidenceNote($target->id, $cite->stance, $cite->locator, $cite->excerpt, $via);
                $note === null || $numbers[] = $note;

                continue;
            }
            $code = $graph->code($target);
            if (! $this->admitted($graph, $target)) {
                $this->withheld[$code] = true;

                continue;
            }
            $this->cited[$code][$via] = true;
            $numbers[] = $this->note('claim', $code, $graph->labels[$target->key()] ?? '', '', $cite->stance->value, $cite->locator, $cite->excerpt, $via);
            if ($cite->stance === Stance::Supports && ! in_array($target->id, $seen, true)) {
                array_push($numbers, ...$this->footnoteNumbersIncludingSupport($graph, $target, [...$seen, $claim->id]));
            }
        }

        return array_values(array_unique($numbers));
    }

    private function admitted(SupportGraph $graph, Node $node): bool
    {
        if (! $this->ceiling->admitsTlp($this->claimTlp[$node->key()] ?? $this->ceiling->incident->default_tlp)) {
            return false;
        }

        return array_all($graph->needs[$node->id] ?? [], fn (Node $needed): bool => $this->admitted($graph, $needed));
    }

    private function evidenceNote(string $evidenceId, Stance $stance, string $locator, string $excerpt, string $via): ?int
    {
        $item = $this->evidence[$evidenceId];
        if (! isset($this->citable[$evidenceId])) {
            $this->withheld[$item->code] = true;

            return null;
        }

        return $this->note('evidence', $item->code, $item->title, $item->sha256, $stance->value, $locator, $excerpt, $via);
    }

    private function auditNote(Event $event, EventData $view): int
    {
        $sequence = DB::table('audit_log')->where('entity_type', 'events')->where('entity_id', $event->id)->where('action', 'created')->value('sequence');

        return $this->note('audit', $event->code, "Incident Status change recorded by {$view->author}, audit entry ".(is_numeric($sequence) ? (int) $sequence : 0), '', '', '', '', $event->code);
    }

    private function note(string $kind, string $reference, string $title, string $sha256, string $stance, string $locator, string $excerpt, string $via): int
    {
        $key = implode("\0", [$kind, $reference, $stance, $locator, $excerpt, $via]);
        if (! isset($this->numbers[$key])) {
            $n = count($this->footnotes) + 1;
            $this->footnotes[] = new ReportFootnoteData($n, $kind, $reference, $title, $sha256, $stance, $locator, $excerpt, $via);
            $this->numbers[$key] = $n;
        }

        return $this->numbers[$key];
    }

    private function stricter(?Tlp $current, Record $record, Incident $incident): Tlp
    {
        $own = Markings::tlp($record, $incident);

        return $current === null || $own->rank() > $current->rank() ? $own : $current;
    }
}
