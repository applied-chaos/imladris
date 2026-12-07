<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\EventData;
use App\Data\ObservationRefData;
use App\Data\TimelineColumnData;
use App\Data\TimelineCountsData;
use App\Data\TimelineData;
use App\Evidence\Evidence;
use App\Exports\ExportCeiling;
use App\Incidents\Incident;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\RelationshipType;
use App\Records\ReviewState;

/** Events in Clock Skew-applied time order, filtered. Computed on every read; nothing about it is stored. */
final class Timeline
{
    public function __construct(private readonly EventViews $views) {}

    /** @param list<string> $columns */
    public function build(Incident $incident, TimelineFilter $filter, array $columns, bool $dropProposed = false, ?int $limit = null, int $offset = 0): TimelineData
    {
        ['total' => $total, 'matched' => $matched, 'events' => $events] = $this->matching($incident, $filter, $dropProposed, null, $limit, $offset);

        return new TimelineData(
            $total,
            $matched,
            count(array_filter($events, static fn (EventData $e): bool => $e->uncited)),
            array_map(static fn (string $key): TimelineColumnData => new TimelineColumnData($key, Columns::LABELS[$key] ?? $key), $columns),
            array_map(static fn (string $key): TimelineColumnData => new TimelineColumnData($key, Columns::LABELS[$key]), Columns::keys()),
            $events,
            $this->counts($incident, $filter, $dropProposed),
        );
    }

    /** Options of each facet counted under every filter but its own. */
    private function counts(Incident $incident, TimelineFilter $filter, bool $dropProposed): TimelineCountsData
    {
        $under = fn (string $facet): array => $this->matching($incident, $filter->without($facet), $dropProposed)['events'];

        return new TimelineCountsData(
            OptionCounts::enums(EventKind::cases(), $under('kind'), static fn (EventData $e): string => $e->kind->value),
            OptionCounts::enums(ReviewState::cases(), $under('review_state'), static fn (EventData $e): string => $e->review_state->value),
            OptionCounts::citations($under('citations')),
            OptionCounts::refs($under('host'), static fn (EventData $e): array => $e->hosts),
            OptionCounts::refs($under('threat_actor'), static fn (EventData $e): array => array_values(array_filter($e->observations, static fn (ObservationRefData $r): bool => $r->kind === Kind::ThreatActor))),
            OptionCounts::enums(ActorSide::cases(), $under('actor_side'), static fn (EventData $e): string => $e->actor_side->value ?? ActorSide::Unknown->value),
            OptionCounts::basis($under('basis')),
        );
    }

    /**
     * @return array{total: int, matched: int, events: list<EventData>, omitted: int, withheld_evidence: list<string>} `total` counts the Incident's Events before filtering, `matched` those passing the filter before `$limit`/`$offset` take a page
     */
    public function matching(Incident $incident, TimelineFilter $filter, bool $dropProposed = false, ?ExportCeiling $ceiling = null, ?int $limit = null, int $offset = 0): array
    {
        $total = Event::query()->where('incident_id', $incident->id)->count();
        $query = Event::query()->select('events.*')->where('events.incident_id', $incident->id);
        $dropProposed && $query->where('events.review_state', '!=', ReviewState::Proposed->value);
        TimelineFilters::apply($query, $filter->toGrammar($this->assignedAddresses($incident, $filter)));
        $count = $limit === null && $offset === 0 ? null : (clone $query)->reorder()->count();
        $limit === null || $query->limit($limit);
        $offset === 0 || $query->offset($offset);
        $matched = $this->views->summaries($incident, array_values($query->get()->all()));

        if ($ceiling === null) {
            return ['total' => $total, 'matched' => $count ?? count($matched), 'events' => $matched, 'omitted' => 0, 'withheld_evidence' => []];
        }
        $kept = array_values(array_filter($matched, static fn (EventData $e): bool => $ceiling->admitsTlp($e->tlp)));
        ['events' => $kept, 'omitted' => $hidden, 'evidence' => $evidence] = $this->withholdReferences($kept, $ceiling);

        return ['total' => $total, 'matched' => count($kept), 'events' => $kept, 'omitted' => count($matched) - count($kept) + $hidden, 'withheld_evidence' => $evidence];
    }

    /**
     * @param  list<EventData>  $events
     * @return array{events: list<EventData>, omitted: int, evidence: list<string>}
     */
    public function withholdReferences(array $events, ExportCeiling $ceiling): array
    {
        $codes = [];
        $evidenceCodes = [];
        foreach ($events as $e) {
            foreach ($e->observations as $ref) {
                $codes[$ref->code] = true;
            }
            foreach ($e->skew === null ? [] : $e->skew->evidence as $code) {
                $evidenceCodes[$code] = true;
            }
        }
        $hiddenObservations = [];
        foreach (Observation::query()->where('incident_id', $ceiling->incident->id)->whereIn('code', array_keys($codes))->get() as $o) {
            $ceiling->admits($o) || $hiddenObservations[$o->code] = true;
        }
        $evidenceIds = [];
        foreach (Evidence::query()->where('incident_id', $ceiling->incident->id)->whereIn('code', array_keys($evidenceCodes))->get(['id']) as $item) {
            $evidenceIds[] = $item->id;
        }
        $visibleEvidence = array_map(static fn (Evidence $e): string => $e->code, array_values($ceiling->evidence($evidenceIds)));
        $hiddenEvidence = array_diff(array_keys($evidenceCodes), $visibleEvidence);

        $hiddenSkews = [];
        $out = [];
        foreach ($events as $e) {
            $e = clone $e;
            $notHidden = static fn (ObservationRefData $r): bool => ! isset($hiddenObservations[$r->code]);
            $e->observations = array_values(array_filter($e->observations, $notHidden));
            $e->hosts = array_values(array_filter($e->hosts, $notHidden));
            $e->sources = array_values(array_filter($e->sources, $notHidden));
            $e->targets = array_values(array_filter($e->targets, $notHidden));
            $e->user_accounts = array_values(array_filter($e->user_accounts, $notHidden));
            $e->threat_actors = array_values(array_filter($e->threat_actors, static fn (string $code): bool => ! isset($hiddenObservations[$code])));
            if ($e->skew !== null && ! $ceiling->admitsTlp($e->skew->tlp)) {
                $hiddenSkews[$e->skew->code] = true;
                $e->skew = null;
            } elseif ($e->skew !== null) {
                $e->skew = clone $e->skew;
                $e->skew->evidence = array_values(array_filter($e->skew->evidence, static fn (string $code): bool => ! in_array($code, $hiddenEvidence, true)));
            }
            $out[] = $e;
        }

        return ['events' => $out, 'omitted' => count($hiddenObservations) + count($hiddenSkews), 'evidence' => array_values($hiddenEvidence)];
    }

    /** @return list<string> */
    private function assignedAddresses(Incident $incident, TimelineFilter $filter): array
    {
        if ($filter->hosts === [] || ! $filter->hostIps) {
            return [];
        }
        $hostIds = Observation::query()->live()->where('incident_id', $incident->id)->whereIn('code', $filter->hosts)->pluck('id')->all();
        $sourceIds = Relationship::query()
            ->where('incident_id', $incident->id)
            ->where('type', RelationshipType::AssignedTo->value)
            ->where('review_state', '!=', ReviewState::Rejected->value)
            ->whereIn('target_id', $hostIds)
            ->pluck('source_id')
            ->all();

        return array_values(Observation::query()->live()->where('incident_id', $incident->id)->whereIn('id', $sourceIds)->where('kind', Kind::IpAddress->value)->get(['code'])->map(static fn (Observation $o): string => $o->code)->all());
    }
}
