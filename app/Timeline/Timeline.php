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
use Carbon\CarbonImmutable;

/** Events in Clock Skew-applied time order, filtered. Computed on every read; nothing about it is stored. */
final class Timeline
{
    public function __construct(private readonly EventViews $views) {}

    /** @param list<string> $columns */
    public function build(Incident $incident, TimelineFilter $filter, array $columns, bool $dropProposed = false): TimelineData
    {
        $views = $this->summaries($incident);
        $events = $this->select($incident, $views, $filter, $dropProposed);

        return new TimelineData(
            count($views),
            count($events),
            count(array_filter($events, static fn (EventData $e): bool => $e->uncited)),
            array_map(static fn (string $key): TimelineColumnData => new TimelineColumnData($key, Columns::LABELS[$key] ?? $key), $columns),
            array_map(static fn (string $key): TimelineColumnData => new TimelineColumnData($key, Columns::LABELS[$key]), Columns::keys()),
            $events,
            $this->counts($incident, $views, $filter, $dropProposed),
        );
    }

    /** @return list<EventData> */
    private function summaries(Incident $incident): array
    {
        return $this->views->summaries($incident, array_values(Event::query()->where('incident_id', $incident->id)->orderBy('position')->get()->all()));
    }

    /**
     * @param  list<EventData>  $views
     * @return list<EventData> in time order
     */
    private function select(Incident $incident, array $views, TimelineFilter $filter, bool $dropProposed): array
    {
        $assigned = $this->assignedAddresses($incident, $filter);
        $matched = array_values(array_filter($views, fn (EventData $e): bool => self::matches($e, $filter, $assigned) && ! ($dropProposed && $e->review_state === ReviewState::Proposed)));
        usort($matched, static fn (EventData $a, EventData $b): int => [$a->time, $a->code] <=> [$b->time, $b->code]);

        return $matched;
    }

    /** @param list<EventData> $views */
    private function counts(Incident $incident, array $views, TimelineFilter $filter, bool $dropProposed): TimelineCountsData
    {
        $under = fn (string $facet): array => $this->select($incident, $views, $filter->without($facet), $dropProposed);

        return new TimelineCountsData(
            OptionCounts::enums(EventKind::cases(), $under('kind'), static fn (EventData $e): string => $e->kind->value),
            OptionCounts::enums(ReviewState::cases(), $under('review_state'), static fn (EventData $e): string => $e->review_state->value),
            OptionCounts::citations($under('citations')),
            OptionCounts::refs($under('host'), static fn (EventData $e): array => $e->hosts),
            OptionCounts::refs($under('threat_actor'), static fn (EventData $e): array => array_values(array_filter($e->observations, static fn (ObservationRefData $r): bool => $r->kind === Kind::ThreatActor))),
        );
    }

    /**
     * @return array{total: int, events: list<EventData>, omitted: int, withheld_evidence: list<string>} `total` counts the Incident's Events before filtering
     */
    public function matching(Incident $incident, TimelineFilter $filter, bool $dropProposed = false, ?ExportCeiling $ceiling = null): array
    {
        $views = $this->summaries($incident);
        $matched = $this->select($incident, $views, $filter, $dropProposed);

        if ($ceiling === null) {
            return ['total' => count($views), 'events' => $matched, 'omitted' => 0, 'withheld_evidence' => []];
        }
        $kept = array_values(array_filter($matched, static fn (EventData $e): bool => $ceiling->admitsTlp($e->tlp)));
        ['events' => $kept, 'omitted' => $hidden, 'evidence' => $evidence] = $this->withholdReferences($kept, $ceiling);

        return ['total' => count($views), 'events' => $kept, 'omitted' => count($matched) - count($kept) + $hidden, 'withheld_evidence' => $evidence];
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

    /** @param list<string> $assigned IP Address codes standing in for the filtered Hosts */
    private static function matches(EventData $e, TimelineFilter $f, array $assigned): bool
    {
        $contains = static fn (string $haystack, string $needle): bool => str_contains(mb_strtolower($haystack), mb_strtolower($needle));

        return ($f->reviewStates === [] || in_array($e->review_state, $f->reviewStates, true))
            && ($f->hosts === [] || array_intersect([...self::codes($e->hosts), ...($assigned === [] ? [] : self::codes($e->observations))], [...$f->hosts, ...$assigned]) !== [])
            && ($f->userAccounts === [] || array_intersect(self::codes($e->user_accounts), $f->userAccounts) !== [])
            && ($f->observations === [] || array_intersect(self::codes($e->observations), $f->observations) !== [])
            && ($f->from === null || CarbonImmutable::parse($e->end_time ?? $e->time)->gte($f->from))
            && ($f->to === null || CarbonImmutable::parse($e->time)->lte($f->to))
            && ($f->kinds === [] || in_array($e->kind, $f->kinds, true))
            && ($f->text === '' || $contains("{$e->code} {$e->title} {$e->description}", $f->text))
            && ($f->threatActor === '' || array_any($e->observations, static fn (ObservationRefData $r): bool => $r->kind === Kind::ThreatActor && $contains("{$r->code} {$r->name}", $f->threatActor)))
            && ($f->attackPattern === '' || array_any($e->attack_patterns, static fn (string $t): bool => $contains($t, $f->attackPattern)))
            && ($f->author === '' || $e->author === $f->author)
            && match ($f->citations) {
                CitationFilter::All => true,
                CitationFilter::Cites => $e->citation_count > 0,
                CitationFilter::Without => $e->uncited,
            };
    }

    /**
     * @param  list<ObservationRefData>  $refs
     * @return list<string>
     */
    private static function codes(array $refs): array
    {
        return array_map(static fn (ObservationRefData $r): string => $r->code, $refs);
    }
}
