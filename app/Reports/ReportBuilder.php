<?php

declare(strict_types=1);

namespace App\Reports;

use App\Actions\ActionStatus;
use App\Actions\CourseOfAction;
use App\Actions\CourseOfActionViews;
use App\Citations\Stance;
use App\Data\ActionTargetData;
use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\ReportActionData;
use App\Data\ReportContentData;
use App\Data\ReportFootnoteData;
use App\Data\ReportIndicatorData;
use App\Data\ReportOmittedData;
use App\Data\ReportStatementData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Exports\ExportCeiling;
use App\Findings\Finding;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportGraphLoader;
use App\Findings\Support\SupportState;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Indicators\IndicatorLink;
use App\Indicators\IndicatorRelation;
use App\Observations\Observation;
use App\Records\Markings;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Review\ReviewKind;
use App\Stix\Run;
use App\Timeline\Event;
use App\Timeline\Timeline;
use App\Timeline\TimelineFilter;
use Illuminate\Support\Facades\DB;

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

    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly Timeline $timeline, private readonly CourseOfActionViews $actionViews) {}

    /** @param  Tlp|null  $limit  the Export Ceiling; the Incident default when null */
    public function build(Incident $incident, ?Tlp $limit = null): ReportContentData
    {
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
        $omitted = ['findings_not_supported' => 0, 'findings_refuted' => 0, 'findings_unreviewed' => 0, 'events_not_supported' => 0, 'events_unreviewed' => 0, 'above_ceiling' => 0, 'citations_withheld' => 0, 'actions_not_supported' => 0, 'actions_abandoned' => 0, 'actions_unreviewed' => 0, 'indicators_not_supported' => 0, 'indicators_unreviewed' => 0];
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
            $notes = $this->footnoteNumbersIncludingSupport($graph, $node, []);
            array_push($summaryNotes, ...$notes);
            $findings[] = new ReportStatementData($finding->code, $finding->statement, $finding->narrative, null, $finding->confidence, $notes, $finding->statement);
            $strictest = $this->stricter($strictest, $finding, $incident);
        }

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
        foreach ($this->timeline->withholdReferences($eligible, $this->ceiling)['events'] as $view) {
            $event = $models->get($view->code);
            assert($event !== null);
            $node = new Node(NodeKind::Event, $event->id);
            $hosts = implode(', ', array_map(static fn (ObservationRefData $h): string => $h->name, $view->hosts));
            $notes = $event->isStatusChange() ? [$this->auditNote($event, $view)] : $this->footnoteNumbersIncludingSupport($graph, $node, []);
            $events[] = new ReportStatementData($event->code, $event->title, $event->description, $view->time, null, $notes, $event->title, $hosts === '' ? '' : "Hosts: {$hosts}");
            $strictest = $this->stricter($strictest, $event, $incident);
        }

        [$taken, $outstanding] = $this->actions($incident, $graph, $omitted, $strictest);

        $indicators = $this->indicators($incident, $graph, $omitted, $strictest);

        $omitted['citations_withheld'] = count($this->withheld);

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
        );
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
