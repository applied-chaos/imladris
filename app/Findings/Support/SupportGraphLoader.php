<?php

declare(strict_types=1);

namespace App\Findings\Support;

use App\Actions\CourseOfAction;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Evidence\Evidence;
use App\Findings\Finding;
use App\Findings\FindingCitation;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Indicators\IndicatorLink;
use App\Indicators\IndicatorRelation;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\ReviewState;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinks;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use Illuminate\Support\Facades\DB;

/** Reads an Incident's claims, Citations and Review States into a `SupportGraph`. */
final class SupportGraphLoader
{
    /** @param list<string> $hiddenEvidence Evidence ids the reader may not see into: labelled by code only */
    public function load(Incident $incident, array $hiddenEvidence): SupportGraph
    {
        $graph = new SupportGraph;
        $set = static function (Node $node, string $code, string $label, ?ReviewState $state = null, ?Principal $author = null) use ($graph): void {
            $graph->codes[$node->key()] = $code;
            $graph->labels[$node->key()] = $label;
            if ($state !== null) {
                $graph->states[$node->key()] = $state;
            }
            if ($author !== null) {
                $graph->authors[$node->key()] = [$author->username, $author->kind];
            }
        };

        foreach (Finding::query()->with('author')->where('incident_id', $incident->id)->get() as $finding) {
            $set(new Node(NodeKind::Finding, $finding->id), $finding->code, $finding->statement, $finding->review_state, $finding->author);
        }

        foreach (Event::query()->with('author')->where('incident_id', $incident->id)->get() as $event) {
            $set(new Node(NodeKind::Event, $event->id), $event->code, $event->description, $event->review_state, $event->author);
        }
        foreach (CourseOfAction::query()->with('author')->where('incident_id', $incident->id)->get() as $action) {
            $set(new Node(NodeKind::CourseOfAction, $action->id), $action->code, $action->name, $action->review_state, $action->author);
        }
        foreach (Indicator::query()->with('author')->where('incident_id', $incident->id)->get() as $indicator) {
            $set(new Node(NodeKind::Indicator, $indicator->id), $indicator->code, $indicator->name, $indicator->review_state, $indicator->author);
        }
        foreach (ClockSkew::query()->with(['author', 'host'])->where('incident_id', $incident->id)->get() as $skew) {
            $set(new Node(NodeKind::ClockSkew, $skew->id), $skew->code, "{$skew->host->name} {$skew->label()}", $skew->review_state, $skew->author);
        }

        $relationships = Relationship::query()->with(['author', 'source', 'target'])->where('incident_id', $incident->id)->get();
        foreach ($relationships as $relationship) {
            $set(new Node(NodeKind::Relationship, $relationship->id), $relationship->code, "{$relationship->source->name} {$relationship->type} {$relationship->target->name}", $relationship->review_state, $relationship->author);
            $graph->needs[$relationship->id] = [new Node(NodeKind::Observation, $relationship->source_id), new Node(NodeKind::Observation, $relationship->target_id)];
        }
        $verdicts = Verdict::query()->with(['author', 'observation'])->where('incident_id', $incident->id)->get();
        foreach ($verdicts as $verdict) {
            $set(new Node(NodeKind::Verdict, $verdict->id), $verdict->code, "{$verdict->observation->name} is {$verdict->verdict->value}", $verdict->review_state, $verdict->author);
            $graph->needs[$verdict->id] = [new Node(NodeKind::Observation, $verdict->observation_id)];
        }
        $links = ReferenceLink::query()->with(['author', 'reference'])->where('incident_id', $incident->id)->get();
        $linkSources = ReferenceLinks::sources($links);
        foreach ($links as $link) {
            $set(new Node(NodeKind::ReferenceLink, $link->id), $link->code, "{$linkSources[$link->id]['name']} {$link->type->value} {$link->reference->name}", $link->review_state, $link->author);
            $graph->needs[$link->id] = [new Node($link->source_type->nodeKind(), $link->source_id)];
        }
        // Only based-on holds an Indicator back: a proposed or rejected Observation it was built from weakens it.
        foreach (IndicatorLink::query()->where('incident_id', $incident->id)->where('relation', IndicatorRelation::BasedOn)->get() as $link) {
            $graph->needs[$link->indicator_id][] = new Node(NodeKind::Observation, (string) $link->observation_id);
        }
        $needed = array_values(array_unique(array_merge(...array_map(static fn (array $nodes): array => array_map(static fn (Node $n): string => $n->id, $nodes), array_values($graph->needs)))));
        foreach (Observation::query()->with('author')->whereIn('id', $needed)->get() as $observation) {
            $set(new Node(NodeKind::Observation, $observation->id), $observation->code, $observation->name, $observation->review_state, $observation->author);
        }

        foreach (Evidence::query()->where('incident_id', $incident->id)->get(['id', 'code', 'title']) as $evidence) {
            $set(new Node(NodeKind::Evidence, $evidence->id), $evidence->code, in_array($evidence->id, $hiddenEvidence, true) ? '' : $evidence->title);
        }

        foreach (Citation::query()->where('incident_id', $incident->id)->whereIn('claim_type', [ClaimType::Finding, ClaimType::Relationship, ClaimType::Verdict, ClaimType::ReferenceLink, ClaimType::Event, ClaimType::CourseOfAction, ClaimType::Indicator])->get() as $citation) {
            $target = new Node(NodeKind::Evidence, $citation->evidence_id);
            if (isset($graph->codes[$target->key()])) {
                $hidden = in_array($citation->evidence_id, $hiddenEvidence, true);
                $graph->citations[$citation->claim_id][] = new SupportCitation($target, $citation->stance, $hidden ? '' : $citation->locator, $hidden ? '' : $citation->excerpt);
            }
        }
        foreach (FindingCitation::query()->where('incident_id', $incident->id)->get() as $cite) {
            $target = new Node($cite->target_type->nodeKind(), $cite->target_id);
            if (isset($graph->codes[$target->key()])) {
                $graph->citations[$cite->finding_id][] = new SupportCitation($target, $cite->stance, $cite->locator, $cite->excerpt);
            }
        }

        $graph->rejecters = $this->rejecters($graph);

        return $graph;
    }

    /**
     * Who rejected each rejected claim, from the audit log.
     *
     * @return array<string, string>
     */
    private function rejecters(SupportGraph $graph): array
    {
        $tables = [NodeKind::Finding->value => 'findings', NodeKind::Relationship->value => 'relationships', NodeKind::Observation->value => 'observations',
            NodeKind::Verdict->value => 'verdicts', NodeKind::ReferenceLink->value => 'reference_links', NodeKind::Event->value => 'events', NodeKind::CourseOfAction->value => 'course_of_actions', NodeKind::Indicator->value => 'indicators'];
        $rejecters = [];
        foreach ($tables as $kind => $table) {
            $ids = [];
            foreach ($graph->states as $key => $state) {
                if ($state === ReviewState::Rejected && str_starts_with($key, "{$kind}:")) {
                    $ids[] = substr($key, strlen($kind) + 1);
                }
            }
            if ($ids === []) {
                continue;
            }
            $rows = DB::table('audit_log')->join('principals', 'principals.id', '=', 'audit_log.author_id')
                ->where('audit_log.entity_type', $table)->whereIn('audit_log.entity_id', $ids)
                ->whereRaw("audit_log.after->>'review_state' = ?", [ReviewState::Rejected->value])
                ->whereRaw("coalesce(audit_log.before->>'review_state', '') <> ?", [ReviewState::Rejected->value])
                ->orderBy('audit_log.sequence')->get(['audit_log.entity_id', 'principals.username']);
            foreach ($rows as $row) {
                if (is_string($row->entity_id) && is_string($row->username)) {
                    $rejecters["{$kind}:{$row->entity_id}"] = $row->username;
                }
            }
        }

        return $rejecters;
    }
}
