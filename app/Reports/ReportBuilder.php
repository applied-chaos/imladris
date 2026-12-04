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
use App\Findings\Finding;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportGraphLoader;
use App\Findings\Support\SupportState;
use App\Incidents\Incident;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\Tlp;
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

    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly Timeline $timeline) {}

    public function build(Incident $incident): ReportContentData
    {
        $this->footnotes = [];
        $this->numbers = [];
        $this->evidence = [];
        foreach (Evidence::query()->where('incident_id', $incident->id)->get() as $item) {
            $this->evidence[$item->id] = $item;
        }
        $this->restricted = array_keys(EvidenceAccess::named(array_keys($this->evidence)));
        $graph = $this->loader->load($incident, $this->restricted);
        $strictest = $incident->default_tlp;

        $findings = [];
        $omitted = ['findings_not_supported' => 0, 'findings_refuted' => 0, 'findings_unreviewed' => 0, 'events_not_supported' => 0, 'events_unreviewed' => 0];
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
            $findings[] = new ReportStatementData($finding->code, $finding->statement, $finding->narrative, null, $finding->confidence, $this->notes($graph, $node, []));
            $strictest = self::stricter($strictest, $finding, $incident);
        }

        $events = [];
        $models = Event::query()->where('incident_id', $incident->id)->get()->keyBy('code');
        $omitted['events_unreviewed'] = $models->filter(static fn (Event $e): bool => ! $e->isStatusChange() && $e->review_state === ReviewState::Proposed)->count();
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
            $hosts = implode(', ', array_map(static fn (ObservationRefData $h): string => $h->name, $view->hosts));
            $notes = $event->isStatusChange() ? [$this->auditNote($event, $view)] : $this->notes($graph, $node, []);
            $events[] = new ReportStatementData($event->code, $event->description, $hosts === '' ? '' : "Hosts: {$hosts}", $view->time, null, $notes);
            $strictest = self::stricter($strictest, $event, $incident);
        }

        return new ReportContentData(
            $incident->code,
            $incident->title,
            $incident->status,
            $incident->summary,
            $strictest,
            $findings,
            $events,
            new ReportOmittedData(...$omitted),
            $this->footnotes,
        );
    }

    /**
     * Footnote numbers for every Citation behind `$claim`: its own, then those of the claims it supports itself with.
     *
     * @param  list<string>  $seen
     * @return list<int>
     */
    private function notes(SupportGraph $graph, Node $claim, array $seen): array
    {
        $numbers = [];
        $via = $graph->code($claim);
        foreach ($graph->linksOf($claim) as $link) {
            $target = $link->target;
            if ($target->kind === NodeKind::Evidence) {
                $numbers[] = $this->evidenceNote($target->id, $link->stance, $link->locator, $link->excerpt, $via);

                continue;
            }
            $code = $graph->code($target);
            $numbers[] = $this->note('claim', $code, $graph->labels[$target->key()] ?? '', '', $link->stance->value, $link->locator, $link->excerpt, $via, false);
            if ($link->stance === Stance::Supports && ! in_array($target->id, $seen, true)) {
                array_push($numbers, ...$this->notes($graph, $target, [...$seen, $claim->id]));
            }
        }

        return array_values(array_unique($numbers));
    }

    private function evidenceNote(string $evidenceId, Stance $stance, string $locator, string $excerpt, string $via): int
    {
        $item = $this->evidence[$evidenceId];
        $hidden = in_array($evidenceId, $this->restricted, true);

        return $this->note('evidence', $item->code, $hidden ? '' : $item->title, $item->sha256, $stance->value, $hidden ? '' : $locator, $hidden ? '' : $excerpt, $via, $hidden);
    }

    private function auditNote(Event $event, EventData $view): int
    {
        $sequence = DB::table('audit_log')->where('entity_type', 'events')->where('entity_id', $event->id)->where('action', 'created')->value('sequence');

        return $this->note('audit', $event->code, "Incident Status change recorded by {$view->author}, audit entry ".(is_numeric($sequence) ? (int) $sequence : 0), '', '', '', '', $event->code, false);
    }

    private function note(string $kind, string $reference, string $title, string $sha256, string $stance, string $locator, string $excerpt, string $via, bool $restricted): int
    {
        $key = implode("\0", [$kind, $reference, $stance, $locator, $excerpt, $via]);
        if (! isset($this->numbers[$key])) {
            $n = count($this->footnotes) + 1;
            $this->footnotes[] = new ReportFootnoteData($n, $kind, $reference, $title, $sha256, $stance, $locator, $excerpt, $via, $restricted);
            $this->numbers[$key] = $n;
        }

        return $this->numbers[$key];
    }

    private static function stricter(Tlp $current, Record $record, Incident $incident): Tlp
    {
        $own = $record->tlp ?? $incident->default_tlp;

        return $own->rank() > $current->rank() ? $own : $current;
    }
}
