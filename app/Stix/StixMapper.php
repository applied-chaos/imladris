<?php

declare(strict_types=1);

namespace App\Stix;

use App\Actions\ActionStatus;
use App\Actions\CourseOfAction;
use App\Actions\CourseOfActionTarget;
use App\Citations\ClaimType;
use App\Data\EventData;
use App\Findings\Finding;
use App\Findings\FindingCitation;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportGraphLoader;
use App\Findings\Support\SupportState;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Indicators\IndicatorRelation;
use App\Indicators\PatternType;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Observations\VerdictValue;
use App\Records\Markings;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\ReferenceData\LinkSource;
use App\ReferenceData\LinkType;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\RefKind;
use App\Reports\IncidentReport;
use App\Reports\ReportStatus;
use App\Timeline\Event;
use App\Timeline\Precision;
use App\Timeline\Timeline;
use App\Timeline\TimelineFilter;
use Carbon\CarbonImmutable;

/**
 * The one mapping from records to STIX 2.1 (ADR 0021), shared by the Incident and Timeline exports. Ids and
 * `created`/`modified` come from record history, so unchanged data re-exports identically.
 */
final class StixMapper
{
    public function __construct(private readonly SupportGraphLoader $loader, private readonly Supporter $supporter, private readonly Timeline $timeline) {}

    public function incident(Incident $incident, StixSettings $settings): StixDocument
    {
        $run = new Run($incident, $settings);
        $citer = new Citer($run);
        $observables = new Observables($run, $citer);
        $references = new References($run);
        $graph = $this->loader->load($incident, $citer->restricted());

        $all = Observation::query()->live()->with(['host', 'target'])->where('incident_id', $incident->id)->orderBy('code')->get();
        $observables->map($this->leaving($run, $all));
        $events = $this->timeline->matching($incident, new TimelineFilter(reviewStates: [ReviewState::Accepted]), ceiling: $run->ceiling)['events'];
        $eventRefs = $this->events($run, $citer, $observables, $events, true);
        $indicators = [];
        $withheld = [];
        $stored = $this->storedIndicators($run, $citer, $observables, $references, $graph, $withheld);
        $vulnerabilities = $this->exposures($run, $citer, $observables, $references, $this->leaving($run, $all->filter(static fn (Observation $o): bool => $o->kind === Kind::Exposure)));
        $samples = [];
        $linkRefs = $this->referenceLinks($run, $citer, $observables, $references, $eventRefs, $samples);
        $claimRefs = $linkRefs;
        $claimRefs += $this->courseOfActions($run, $citer, $observables, $references, $graph, $vulnerabilities);

        foreach ($this->leaving($run, Relationship::query()->where('incident_id', $incident->id)->orderBy('code')->get()) as $r) {
            $source = $observables->refs[$r->source_id] ?? null;
            $target = $observables->refs[$r->target_id] ?? null;
            if ($source === null || $target === null || $source === $target) {
                continue;
            }
            $claim = $citer->claim($r, ClaimType::Relationship);
            $id = $run->add([
                ...$run->common($r, 'relationship', Ids::own('relationship', $r->id)),
                'relationship_type' => $r->type,
                'source_ref' => $source,
                'target_ref' => $target,
                ...array_filter(['description' => $r->description, 'confidence' => $r->confidence, 'start_time' => $r->start_time === null ? null : Run::time($r->start_time), 'stop_time' => $r->stop_time === null ? null : Run::time($r->stop_time)], static fn (mixed $v): bool => $v !== null && $v !== ''),
            ]);
            $run->extend($id, Extensions::CLAIM, $claim['body']);
            $claimRefs[NodeKind::Relationship->value.':'.$r->id] = $id;
        }

        foreach ($this->leaving($run, Verdict::query()->with('observation')->where('incident_id', $incident->id)->orderBy('code')->get()) as $v) {
            $ref = $observables->refs[$v->observation_id] ?? null;
            if ($ref === null || ! $this->supported($graph, NodeKind::Verdict, $v)) {
                continue;
            }
            $claim = $citer->claim($v, ClaimType::Verdict, ['observation' => $v->observation->code, 'verdict' => $v->verdict->value, 'confidence' => $v->confidence]);
            $run->pushExtension($ref, Extensions::VERDICT, 'verdicts', $claim['body']);
            $run->touch($ref, $v->updated_at);
            $claimRefs[NodeKind::Verdict->value.':'.$v->id] = $ref;
            $pattern = $v->verdict === VerdictValue::Malicious ? $observables->pattern($v->observation) : null;
            if ($pattern !== null) {
                $id = Ids::own('indicator', $pattern);
                if (! isset($stored[$id]) && ! isset($withheld[$id])) {
                    $run->add([
                        ...$run->common($v, 'indicator', $id),
                        'name' => "Malicious: {$v->observation->name}",
                        'indicator_types' => ['malicious-activity'],
                        'pattern' => $pattern,
                        'pattern_type' => 'stix',
                        'pattern_version' => '2.1',
                        'valid_from' => Run::time($v->created_at),
                        ...($v->confidence === null ? [] : ['confidence' => $v->confidence]),
                    ]);
                    $run->extend($id, Extensions::CLAIM, $claim['body']);
                }
                $indicators[$id][] = $v;
            }
        }

        $this->sightings($run, $indicators, $events, $eventRefs);
        $this->indicates($run, $indicators, $samples);

        $incidentRef = $run->ceiling->admits($incident) ? Ids::own('incident', $incident->id) : null;
        $this->findings($run, $citer, $graph, $claimRefs, $incidentRef);
        $this->report($run, $incidentRef);
        $this->incidentObject($run, $incidentRef);

        return $this->document($run);
    }

    /**
     * The Timeline as STIX: the Events given (already through the ceiling) and the Observations they link to.
     *
     * @param  list<EventData>  $events
     */
    public function timeline(Incident $incident, StixSettings $settings, array $events, bool $withCitations): StixDocument
    {
        $run = new Run($incident, $settings);
        $citer = new Citer($run);
        $observables = new Observables($run, $citer);
        $references = new References($run);

        $codes = [];
        foreach ($events as $e) {
            foreach ($e->observations as $ref) {
                $codes[$ref->code] = true;
            }
        }
        $linked = Observation::query()->live()->with(['host', 'target'])->where('incident_id', $incident->id)->where('review_state', ReviewState::Accepted)->whereIn('code', array_keys($codes))->orderBy('code')->get();
        $hostIds = $linked->pluck('host_id')->filter()->all();
        $hosts = Observation::query()->live()->with('host')->whereIn('id', $hostIds)->get();
        $observables->map($this->leaving($run, $linked->merge($hosts)->unique('id')->sortBy('code')));
        $eventRefs = $this->events($run, $citer, $observables, $events, $withCitations);
        $this->referenceLinks($run, $citer, $observables, $references, $eventRefs);

        return $this->document($run);
    }

    /**
     * Accepted records within the ceiling; accepted ones above it are counted.
     *
     * @template T of Record
     *
     * @param  iterable<T>  $records
     * @return list<T>
     */
    private function leaving(Run $run, iterable $records): array
    {
        $out = [];
        foreach ($records as $record) {
            if ($record->getAttribute('review_state') !== ReviewState::Accepted) {
                continue;
            }
            if ($run->ceiling->admits($record)) {
                $out[] = $record;
            } else {
                $run->omittedAboveCeiling++;
            }
        }

        return $out;
    }

    private function supported(SupportGraph $graph, NodeKind $kind, Record $record): bool
    {
        return $this->supporter->evaluate($graph, new Node($kind, $record->id))->state === SupportState::Supported;
    }

    /**
     * @param  list<EventData>  $events
     * @return array<string, string> Event id to its STIX id
     */
    private function events(Run $run, Citer $citer, Observables $observables, array $events, bool $withCitations): array
    {
        $byCode = [];
        foreach ($observables->mapped as $id => $o) {
            $byCode[$o->code] = $observables->refs[$id];
        }
        $models = Event::query()->where('incident_id', $run->incident->id)->whereIn('code', array_map(static fn (EventData $e): string => $e->code, $events))->get()->keyBy('code');
        $refs = [];
        foreach ($events as $view) {
            $event = $models->get($view->code);
            if ($event === null || $event->isStatusChange()) {
                continue;
            }
            $claim = $withCitations ? $citer->claim($event, ClaimType::Event, ['review_state' => $event->review_state->value]) : ['body' => ['code' => $event->code, 'pap' => $view->pap->value, 'review_state' => $event->review_state->value], 'refs' => []];
            $linked = array_values(array_unique(array_filter(array_map(static fn ($r): ?string => $byCode[$r->code] ?? null, $view->observations))));
            $sources = array_values(array_unique(array_filter(array_map(static fn ($r): ?string => $byCode[$r->code] ?? null, $view->sources))));
            $targets = array_values(array_unique(array_filter(array_map(static fn ($r): ?string => $byCode[$r->code] ?? null, $view->targets))));
            $id = Ids::own(Extensions::EVENT, $event->id);
            $observedRef = $linked === [] ? null : $this->observedData($run, $event, $view, $linked);
            $object = $run->withExtension([
                ...$run->common($event, Extensions::EVENT, $id),
                'name' => $event->title,
                'description' => $event->description,
                'time' => $view->time,
                'recorded_time' => $view->recorded_time,
                ...($view->end_time === null ? [] : ['end_time' => $view->end_time]),
                'precision' => $view->precision->value,
                'event_kind' => $event->kind->value,
                ...($event->source_zone === '' ? [] : ['source_zone' => $event->source_zone]),
                ...($event->actor_side === null ? [] : ['actor_side' => $event->actor_side->value]),
                ...($event->basis === null ? [] : ['basis' => $event->basis->value]),
                ...($event->confidence === null ? [] : ['confidence' => $event->confidence]),
                ...($linked === [] ? [] : ['observable_refs' => $linked]),
                ...($sources === [] ? [] : ['x_imladris_source_refs' => $sources]),
                ...($targets === [] ? [] : ['x_imladris_target_refs' => $targets]),
                ...($observedRef === null ? [] : ['observed_data_ref' => $observedRef]),
            ], Extensions::EVENT, 'new-sdo');
            $run->add($object);
            $run->extend($id, Extensions::CLAIM, $claim['body']);
            $refs[$event->id] = $id;
        }

        return $refs;
    }

    /**
     * The standard-consumer view of an Event (ADR 0030): one sighting-free observed-data per Event.
     *
     * @param  list<string>  $linked
     */
    private function observedData(Run $run, Event $event, EventData $view, array $linked): string
    {
        $first = CarbonImmutable::parse($view->time)->utc();
        $last = $view->end_time !== null ? CarbonImmutable::parse($view->end_time)->utc() : match ($view->precision) {
            Precision::Second => $first,
            Precision::Minute => $first->startOfMinute()->addMinute()->subMillisecond(),
            Precision::Hour => $first->startOfHour()->addHour()->subMillisecond(),
            Precision::Day => $first->startOfDay()->addDay()->subMillisecond(),
        };

        return $run->add([
            ...$run->common($event, 'observed-data', Ids::own('observed-data', $event->id)),
            'first_observed' => Run::time($first),
            'last_observed' => Run::time($last),
            'number_observed' => 1,
            'object_refs' => $linked,
        ]);
    }

    /**
     * One sighting per exported indicator, counting the exported Events linked directly to the Observations whose
     * Malicious Verdicts produced it (ADR 0030). Derived here, never stored.
     *
     * @param  array<string, non-empty-list<Verdict>>  $indicators  indicator id to its Verdicts
     * @param  list<EventData>  $events
     * @param  array<string, string>  $eventRefs
     */
    private function sightings(Run $run, array $indicators, array $events, array $eventRefs): void
    {
        $models = Event::query()->where('incident_id', $run->incident->id)->whereIn('id', array_keys($eventRefs))->get()->keyBy('code');
        foreach ($indicators as $indicatorId => $verdicts) {
            $codes = array_flip(array_map(static fn (Verdict $v): string => $v->observation->code, $verdicts));
            $counted = [];
            foreach ($events as $view) {
                $model = $models->get($view->code);
                if ($model !== null && array_intersect_key($codes, array_flip(array_map(static fn ($r): string => $r->code, $view->observations))) !== []) {
                    $counted[] = [$view, $model];
                }
            }
            if ($counted === []) {
                continue;
            }
            $first = min(array_map(static fn (array $c): CarbonImmutable => CarbonImmutable::parse($c[0]->time), $counted));
            $last = max(array_map(static fn (array $c): CarbonImmutable => CarbonImmutable::parse($c[0]->end_time ?? $c[0]->time), $counted));
            $records = [...$verdicts, ...array_column($counted, 1)];
            $run->add([
                'type' => 'sighting',
                'spec_version' => '2.1',
                'id' => Ids::own('sighting', $run->incident->id.'|'.$indicatorId),
                'created_by_ref' => $run->organisation,
                'created' => Run::time(min(array_map(static fn (Verdict $v): CarbonImmutable => CarbonImmutable::instance($v->created_at), $verdicts))),
                'modified' => Run::time(max(array_map(static fn (Record $r): CarbonImmutable => CarbonImmutable::instance($r->updated_at), $records))),
                'object_marking_refs' => [$run->marking(self::strictest($run, $records))],
                'first_seen' => Run::time($first),
                'last_seen' => Run::time($last),
                'count' => count($counted),
                'sighting_of_ref' => $indicatorId,
                'where_sighted_refs' => [$run->organisation],
            ]);
        }
    }

    /**
     * @param  array<string, non-empty-list<Verdict>>  $indicators  indicator id to its Verdicts
     * @param  array<string, list<array{string, ReferenceLink}>>  $samples
     */
    private function indicates(Run $run, array $indicators, array $samples): void
    {
        foreach ($indicators as $indicatorId => $verdicts) {
            $links = [];
            foreach ($verdicts as $verdict) {
                foreach ($samples[$verdict->observation_id] ?? [] as [$malware, $link]) {
                    $links[$malware][$link->id] = $link;
                }
            }
            foreach ($links as $malware => $held) {
                $records = [...$verdicts, ...array_values($held)];
                $run->add([
                    'type' => 'relationship',
                    'spec_version' => '2.1',
                    'id' => Ids::own('relationship', "{$indicatorId}|indicates|{$malware}"),
                    'created_by_ref' => $run->organisation,
                    'created' => Run::time(CarbonImmutable::instance(max(array_map(static fn (Record $r): CarbonImmutable => CarbonImmutable::instance($r->created_at), $records)))),
                    'modified' => Run::time(CarbonImmutable::instance(max(array_map(static fn (Record $r): CarbonImmutable => CarbonImmutable::instance($r->updated_at), $records)))),
                    'object_marking_refs' => [$run->marking(self::strictest($run, $records))],
                    'relationship_type' => 'indicates',
                    'source_ref' => $indicatorId,
                    'target_ref' => $malware,
                ]);
            }
        }
    }

    /**
     * Accepted, Supported Indicators within the ceiling, left out too when any `based-on` Observation is above it (the
     * pattern usually embeds its values). Written before the Verdict-synthesised ones so a shared id keeps the stored record.
     *
     * @param  array<string, true>  $withheld  ids of accepted Indicators left out by the ceiling, so a Verdict does not re-create their pattern
     * @return array<string, true> exported STIX ids
     */
    private function storedIndicators(Run $run, Citer $citer, Observables $observables, References $references, SupportGraph $graph, array &$withheld): array
    {
        $out = [];
        $all = Indicator::query()->with(['links.observation', 'links.reference'])->where('incident_id', $run->incident->id)->orderBy('code')->get();
        foreach ($all as $indicator) {
            if ($indicator->review_state === ReviewState::Accepted && ! $run->ceiling->admits($indicator)) {
                $withheld[self::indicatorId($indicator)] = true;
            }
        }
        foreach ($this->leaving($run, $all) as $indicator) {
            if (! $this->supported($graph, NodeKind::Indicator, $indicator)) {
                continue;
            }
            $links = $indicator->links->sortBy(['created_at', 'id']);
            $based = $links->filter(static fn ($l): bool => $l->relation === IndicatorRelation::BasedOn && $l->observation !== null);
            if ($based->contains(static fn ($l): bool => $l->observation !== null && ! $run->ceiling->admits($l->observation))) {
                $run->omittedAboveCeiling++;
                $withheld[self::indicatorId($indicator)] = true;

                continue;
            }
            $claim = $citer->claim($indicator, ClaimType::Indicator, ['review_state' => $indicator->review_state->value]);
            $id = self::indicatorId($indicator);
            $run->add([
                ...$run->common($indicator, 'indicator', $id),
                'name' => $indicator->name,
                ...($indicator->description === '' ? [] : ['description' => $indicator->description]),
                'pattern' => $indicator->pattern,
                'pattern_type' => $indicator->pattern_type->value,
                ...($indicator->pattern_version === null ? [] : ['pattern_version' => $indicator->pattern_version]),
                'valid_from' => Run::time($indicator->valid_from),
                ...($indicator->valid_until === null ? [] : ['valid_until' => Run::time($indicator->valid_until)]),
                ...($indicator->indicator_types === [] ? [] : ['indicator_types' => $indicator->indicator_types]),
                ...($indicator->kill_chain_phases === [] ? [] : ['kill_chain_phases' => array_map(static fn (string $p): array => ['kill_chain_name' => 'mitre-attack', 'phase_name' => $p], $indicator->kill_chain_phases)]),
                ...($indicator->confidence === null ? [] : ['confidence' => $indicator->confidence]),
            ]);
            $run->extend($id, Extensions::CLAIM, $claim['body']);
            $out[$id] = true;

            foreach ($links as $link) {
                $target = $link->observation !== null ? ($observables->refs[$link->observation->id] ?? null) : ($link->reference === null ? null : $references->ref($link->reference));
                if ($target === null) {
                    continue;
                }
                $run->add([
                    ...$run->common($indicator, 'relationship', Ids::own('relationship', $link->id)),
                    'relationship_type' => $link->relation->value,
                    'source_ref' => $id,
                    'target_ref' => $target,
                ]);
            }
        }

        return $out;
    }

    private static function indicatorId(Indicator $indicator): string
    {
        return Ids::own('indicator', $indicator->pattern_type === PatternType::Stix ? $indicator->pattern : "{$indicator->pattern_type->value}|{$indicator->pattern}");
    }

    /** @param list<Record> $records */
    private static function strictest(Run $run, array $records): Tlp
    {
        return array_reduce($records, static fn (?Tlp $carry, Record $r): Tlp => $carry === null || Markings::tlp($r, $run->incident)->rank() > $carry->rank() ? Markings::tlp($r, $run->incident) : $carry) ?? Tlp::Amber;
    }

    /**
     * Accepted, non-abandoned actions within the ceiling (a `done` one also Supported), with `mitigates` and `remediates`
     * relationships to the targets that are exported themselves; an Exposure stands for its vulnerability (STIX
     * relationships cannot point at relationships).
     *
     * @param  array<string, string>  $vulnerabilities  exported Exposure id to the vulnerability STIX id
     * @return array<string, string> `course_of_action:<id>` to its STIX id
     */
    private function courseOfActions(Run $run, Citer $citer, Observables $observables, References $references, SupportGraph $graph, array $vulnerabilities): array
    {
        $out = [];
        $actions = $this->leaving($run, CourseOfAction::query()->with(['owner', 'targets.observation', 'targets.reference'])->where('incident_id', $run->incident->id)->orderBy('code')->get());
        foreach ($actions as $action) {
            if ($action->status === ActionStatus::Abandoned || ($action->claimsAFact() && ! $this->supported($graph, NodeKind::CourseOfAction, $action))) {
                continue;
            }
            $claim = $citer->claim($action, ClaimType::CourseOfAction, ['review_state' => $action->review_state->value]);
            $id = Ids::own('course-of-action', $action->id);
            $run->add([
                ...$run->common($action, 'course-of-action', $id),
                'name' => $action->name,
                ...($action->description === '' ? [] : ['description' => $action->description]),
                ...($action->confidence === null ? [] : ['confidence' => $action->confidence]),
            ]);
            $run->extend($id, Extensions::CLAIM, $claim['body']);
            $run->extend($id, Extensions::COURSE_OF_ACTION, array_filter([
                'status' => $action->status->value,
                'due' => $action->due?->toDateString(),
                'done_at' => $action->done_at === null ? null : Run::time($action->done_at),
                'owner' => $run->settings->nameIndividuals && $action->owner !== null ? ($action->owner->effectiveName() !== '' ? $action->owner->effectiveName() : $action->owner->username) : null,
            ], static fn (mixed $v): bool => $v !== null));
            $out[NodeKind::CourseOfAction->value.':'.$action->id] = $id;

            foreach ($action->targets->sortBy(['created_at', 'id']) as $target) {
                $ref = $this->targetRef($target, $observables, $references, $vulnerabilities);
                if ($ref === null) {
                    continue;
                }
                $run->add([
                    ...$run->common($action, 'relationship', Ids::own('relationship', $target->id)),
                    'relationship_type' => $target->relation->value,
                    'source_ref' => $id,
                    'target_ref' => $ref,
                ]);
            }
        }

        return $out;
    }

    /** @param array<string, string> $vulnerabilities */
    private function targetRef(CourseOfActionTarget $target, Observables $observables, References $references, array $vulnerabilities): ?string
    {
        if ($target->observation !== null) {
            return $target->observation->kind === Kind::Exposure ? ($vulnerabilities[$target->observation->id] ?? null) : ($observables->refs[$target->observation->id] ?? null);
        }

        return $target->reference === null ? null : $references->ref($target->reference);
    }

    /**
     * @param  list<Observation>  $exposures
     * @return array<string, string> exported Exposure id to the vulnerability STIX id
     */
    private function exposures(Run $run, Citer $citer, Observables $observables, References $references, array $exposures): array
    {
        $vulnerabilities = [];
        foreach ($exposures as $o) {
            $target = $o->target;
            $host = $target === null ? null : ($target->kind === Kind::Service ? ($observables->refs[$target->id] ?? null) : ($observables->refs[$target->id] ?? null));
            if ($target === null || $host === null) {
                continue;
            }
            $d = $o->details;
            $cve = is_string($d['vulnerability'] ?? null) ? $d['vulnerability'] : null;
            $weakness = is_string($d['weakness'] ?? null) ? $d['weakness'] : '';
            $vulnerability = $cve === null ? null : $references->vulnerability($cve);
            if ($vulnerability === null && $weakness !== '') {
                $vulnerability = $run->add([
                    ...$run->common($o, 'vulnerability', Ids::own('vulnerability', mb_strtolower($weakness))),
                    'name' => $weakness,
                ]);
            }
            if ($vulnerability === null) {
                continue;
            }
            $claim = $citer->claim($o, ClaimType::Observation);
            $id = $run->add([
                ...$run->common($o, 'relationship', Ids::own('relationship', $o->id)),
                'relationship_type' => 'exposed-to',
                'source_ref' => $host,
                'target_ref' => $vulnerability,
                ...(is_int($d['confidence'] ?? null) ? ['confidence' => $d['confidence']] : []),
            ]);
            $run->extend($id, Extensions::CLAIM, $claim['body']);
            $run->extend($id, Extensions::EXPOSURE, array_filter([
                'status' => $d['status'] ?? 'suspected',
                'service' => $target->kind === Kind::Service ? ['protocol' => $target->details['protocol'] ?? null, 'port' => $target->details['port'] ?? null] : null,
            ], static fn (mixed $v): bool => $v !== null));
            $observables->refs[$o->id] = $id;
            $observables->mapped[$o->id] = $o;
            $vulnerabilities[$o->id] = $vulnerability;
        }

        return $vulnerabilities;
    }

    /**
     * @param  array<string, string>  $eventRefs
     * @param  array<string, list<array{string, ReferenceLink}>>  $samples  filled with each File id's exported `sample-of` links to Malware, as (malware id, link)
     * @return array<string, string> `reference_link:<id>` to the relationship standing for it
     */
    private function referenceLinks(Run $run, Citer $citer, Observables $observables, References $references, array $eventRefs, array &$samples = []): array
    {
        $out = [];
        $links = ReferenceLink::query()->with('reference')->where('incident_id', $run->incident->id)->orderBy('code')->get();
        foreach ($this->leaving($run, $links) as $link) {
            $source = $link->source_type === LinkSource::Event ? ($eventRefs[$link->source_id] ?? null) : ($observables->refs[$link->source_id] ?? null);
            if ($source === null) {
                continue;
            }
            $reference = $references->ref($link->reference);
            [$from, $to] = $link->type === LinkType::AttributedTo ? [$reference, $source] : [$source, $reference];
            $claim = $citer->claim($link, ClaimType::ReferenceLink);
            $id = $run->add([
                ...$run->common($link, 'relationship', Ids::own('relationship', $link->id)),
                'relationship_type' => $link->type->value,
                'source_ref' => $from,
                'target_ref' => $to,
                ...array_filter(['description' => $link->description, 'confidence' => $link->confidence], static fn (mixed $v): bool => $v !== null && $v !== ''),
            ]);
            $run->extend($id, Extensions::CLAIM, $claim['body']);
            $out[NodeKind::ReferenceLink->value.':'.$link->id] = $id;
            if ($link->type === LinkType::SampleOf && $link->reference->kind === RefKind::Malware) {
                $samples[$link->source_id][] = [$reference, $link];
            }
        }

        return $out;
    }

    /** @param array<string, string> $claimRefs */
    private function findings(Run $run, Citer $citer, SupportGraph $graph, array $claimRefs, ?string $incidentRef): void
    {
        $exportable = [];
        foreach ($this->leaving($run, Finding::query()->where('incident_id', $run->incident->id)->orderBy('code')->get()) as $f) {
            if ($this->supported($graph, NodeKind::Finding, $f)) {
                $exportable[$f->id] = $f;
                $claimRefs[NodeKind::Finding->value.':'.$f->id] = Ids::own('note', $f->id);
            }
        }
        $links = FindingCitation::query()->whereIn('finding_id', array_keys($exportable))->orderBy('created_at')->orderBy('id')->get()->groupBy('finding_id');
        foreach ($exportable as $f) {
            $claim = $citer->claim($f, ClaimType::Finding, ['support' => SupportState::Supported->value]);
            $refs = $incidentRef === null ? [] : [$incidentRef];
            array_push($refs, ...$claim['refs']);
            $citations = $claim['body']['citations'] ?? [];
            $withheld = $claim['body']['citations_withheld'];
            assert(is_array($citations) && is_int($withheld));
            foreach ($links->get($f->id, []) as $link) {
                $target = $claimRefs[$link->target_type->nodeKind()->value.':'.$link->target_id] ?? null;
                if ($target === null) {
                    $withheld++;
                    $run->citationsWithheld++;

                    continue;
                }
                $refs[] = $target;
                $citations[] = ['target_ref' => $target, 'stance' => $link->stance->value, 'locator' => $link->locator, 'excerpt' => $link->excerpt];
            }
            $refs = array_values(array_unique($refs));
            if ($refs === []) {
                $run->omittedAboveCeiling++;

                continue;
            }
            $id = $run->add([
                ...$run->common($f, 'note', Ids::own('note', $f->id)),
                'abstract' => $f->statement,
                'content' => $f->narrative !== '' ? $f->narrative : $f->statement,
                'object_refs' => $refs,
                ...($run->settings->nameIndividuals ? ['authors' => [$f->author->effectiveName() !== '' ? $f->author->effectiveName() : $f->author->username]] : []),
                ...($f->confidence === null ? [] : ['confidence' => $f->confidence]),
            ]);
            $run->extend($id, Extensions::CLAIM, [...$claim['body'], ...($citations === [] ? [] : ['citations' => $citations]), 'citations_withheld' => $withheld]);
        }
    }

    private function report(Run $run, ?string $incidentRef): void
    {
        $report = IncidentReport::query()->where('incident_id', $run->incident->id)->where('status', ReportStatus::Approved)->orderByDesc('approved_at')->orderByDesc('id')->first();
        if ($report === null || $report->approved_at === null) {
            return;
        }
        if (! $run->ceiling->admits($report)) {
            $run->omittedAboveCeiling++;

            return;
        }
        $refs = $incidentRef === null ? [] : [$incidentRef];
        foreach ($run->objects as $id => $object) {
            if (! in_array($object['type'], ['marking-definition', 'extension-definition'], true)) {
                $refs[] = $id;
            }
        }
        $id = Ids::own('report', $report->id);
        $run->add([
            ...$run->common($report, 'report', $id),
            'name' => "{$report->code}: {$run->incident->title}",
            'description' => $run->incident->summary,
            'report_types' => ['threat-report'],
            'published' => Run::time($report->approved_at),
            'object_refs' => $refs,
        ]);
    }

    private function incidentObject(Run $run, ?string $ref): void
    {
        if ($ref === null) {
            return;
        }
        $incident = $run->incident;
        $run->add([
            ...$run->common($incident, 'incident', $ref),
            'name' => $incident->title,
            ...($incident->summary === '' ? [] : ['description' => $incident->summary]),
        ]);
        $run->extend($ref, Extensions::EXPORT, [
            'code' => $incident->code,
            'status' => $incident->status->value,
            'ceiling' => $run->ceiling->limit->value,
            'omitted_above_ceiling' => $run->omittedAboveCeiling,
            'citations_withheld' => $run->citationsWithheld,
        ]);
    }

    private function document(Run $run): StixDocument
    {
        $run->finish();
        $objects = array_values($run->objects);
        usort($objects, static fn (array $a, array $b): int => [$a['type'], $a['id']] <=> [$b['type'], $b['id']]);

        return new StixDocument(
            ['type' => 'bundle', 'id' => 'bundle--'.substr(Ids::own('bundle', Ids::canonical($objects)), 8), 'objects' => $objects],
            count($objects),
            $run->omittedAboveCeiling,
            $run->citationsWithheld,
        );
    }
}
