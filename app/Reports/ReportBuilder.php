<?php

declare(strict_types=1);

namespace App\Reports;

use App\Citations\Stance;
use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\ReportContentData;
use App\Data\ReportFootnoteData;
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
use App\Records\Markings;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Review\ReviewKind;
use App\Timeline\Event;
use App\Timeline\Timeline;
use App\Timeline\TimelineFilter;
use Illuminate\Support\Facades\DB;

/**
 * Builds the content of an Incident Report: accepted Findings and Events that are Supported (a status change counts
 * through the audit log instead), each footnoted to the Citations behind it. Anything else is counted, not shown.
 * Restricted Evidence is footnoted by code and hash only, whoever reads the Report.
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

    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly Timeline $timeline) {}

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
        $omitted = ['findings_not_supported' => 0, 'findings_refuted' => 0, 'findings_unreviewed' => 0, 'events_not_supported' => 0, 'events_unreviewed' => 0, 'above_ceiling' => 0, 'citations_withheld' => 0];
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
            $findings[] = new ReportStatementData($finding->code, $finding->statement, $finding->narrative, null, $finding->confidence, $this->footnoteNumbersIncludingSupport($graph, $node, []));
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
            $events[] = new ReportStatementData($event->code, $event->description, $hosts === '' ? '' : "Hosts: {$hosts}", $view->time, null, $notes);
            $strictest = $this->stricter($strictest, $event, $incident);
        }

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
        );
    }

    /**
     * @param  list<string>  $seen
     * @return list<int>
     */
    private function footnoteNumbersIncludingSupport(SupportGraph $graph, Node $claim, array $seen): array
    {
        $numbers = [];
        $via = $graph->code($claim);
        foreach ($graph->linksOf($claim) as $link) {
            $target = $link->target;
            if ($target->kind === NodeKind::Evidence) {
                $note = $this->evidenceNote($target->id, $link->stance, $link->locator, $link->excerpt, $via);
                $note === null || $numbers[] = $note;

                continue;
            }
            $code = $graph->code($target);
            if (! $this->admitted($graph, $target)) {
                $this->withheld[$code] = true;

                continue;
            }
            $numbers[] = $this->note('claim', $code, $graph->labels[$target->key()] ?? '', '', $link->stance->value, $link->locator, $link->excerpt, $via);
            if ($link->stance === Stance::Supports && ! in_array($target->id, $seen, true)) {
                array_push($numbers, ...$this->footnoteNumbersIncludingSupport($graph, $target, [...$seen, $claim->id]));
            }
        }

        return array_values(array_unique($numbers));
    }

    /** A claim may be footnoted when it and everything it is about (the Observations of a Relationship, Verdict or Link) is within the ceiling. */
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
