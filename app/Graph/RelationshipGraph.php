<?php

declare(strict_types=1);

namespace App\Graph;

use App\Citations\ClaimType;
use App\Data\GraphData;
use App\Data\GraphEdgeData;
use App\Data\GraphEventData;
use App\Data\GraphNodeData;
use App\Data\GraphReferenceData;
use App\Data\GraphVerdictData;
use App\Data\ReachData;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Observation;
use App\Observations\ObservationPresenter;
use App\Observations\ObservationReference;
use App\Observations\Reach;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Confidence;
use App\Records\ReviewState;
use App\Timeline\Event;
use App\Timeline\EventLink;
use App\Timeline\EventViews;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** The Relationship and typed-reference neighbourhood of one Observation, for the explorer. Rejected records are never drawn. */
final class RelationshipGraph
{
    public const MAX_DEPTH = 3;

    public function __construct(private readonly ObservationPresenter $presenter, private readonly EventViews $eventViews) {}

    /**
     * @param  list<string>  $expand  codes of nodes to open one more hop
     * @param  list<string>  $types  only these Relationship types; empty means all
     *
     * @throws ModelNotFoundException when `$root` is not a live Observation of the Incident
     */
    public function build(
        Incident $incident,
        Principal $viewer,
        string $root,
        int $depth,
        array $expand,
        array $types,
        ?CarbonInterface $since,
        ?CarbonInterface $until,
        ReviewFilter $review,
    ): GraphData {
        $everything = Observation::query()->live()->where('incident_id', $incident->id)->with('author')->get()->keyBy('id');
        $byCode = $everything->keyBy('code');
        $rootObservation = $byCode->get($root) ?? throw (new ModelNotFoundException)->setModel(Observation::class);

        $allowed = $review === ReviewFilter::Accepted ? [ReviewState::Accepted] : [ReviewState::Accepted, ReviewState::Proposed];
        $observations = $everything->filter(static fn (Observation $o): bool => in_array($o->review_state, $allowed, true)
            || ($o->id === $rootObservation->id && $o->review_state !== ReviewState::Rejected))->all();

        $live = Relationship::query()->where('incident_id', $incident->id)->with('author')->orderBy('code')->get()
            ->filter(static fn (Relationship $r): bool => in_array($r->review_state, $allowed, true))->values();
        $available = array_values(array_unique($live->map(static fn (Relationship $r): string => $r->type)->all()));
        sort($available);

        $wanted = $live->filter(static fn (Relationship $r): bool => ($types === [] || in_array($r->type, $types, true))
            && self::overlaps($r, $since, $until)
            && isset($observations[$r->source_id], $observations[$r->target_id]))->values();

        $references = ObservationReference::query()->whereIn('observation_id', array_keys($observations))->whereIn('referenced_id', array_keys($observations))
            ->orderBy('field')->orderBy('position')->get();

        $adjacent = Neighbourhood::adjacency([
            ...$wanted->map(static fn (Relationship $r): array => [$r->source_id, $r->target_id])->all(),
            ...$references->map(static fn (ObservationReference $r): array => [$r->observation_id, $r->referenced_id])->all(),
        ]);
        $expandIds = array_values(array_filter(array_map(static fn (string $c): ?string => $byCode->get($c)?->id, $expand)));
        $hood = Neighbourhood::reach($adjacent, $rootObservation->id, $depth, $expandIds);

        $edges = $wanted->filter(static fn (Relationship $r): bool => isset($hood->depths[$r->source_id], $hood->depths[$r->target_id]))->values();
        $citations = $this->presenter->citations(ClaimType::Relationship, array_values($edges->map(static fn (Relationship $r): string => $r->id)->all()), $viewer);
        $verdicts = $this->verdicts(array_keys($hood->depths));
        $events = $this->events($incident, array_keys($hood->depths), $allowed);
        $reach = Reach::of($incident, $allowed);

        $drawn = array_values($references
            ->filter(static fn (ObservationReference $r): bool => isset($hood->depths[$r->observation_id], $hood->depths[$r->referenced_id]))
            ->map(static fn (ObservationReference $r): GraphReferenceData => new GraphReferenceData($observations[$r->observation_id]->code, $r->field, $observations[$r->referenced_id]->code))
            ->sortBy(static fn (GraphReferenceData $r): string => "{$r->source}|{$r->field}|{$r->target}")->all());

        $ids = array_keys($hood->depths);
        usort($ids, static fn (string $a, string $b): int => [$hood->depths[$a], $observations[$a]->code] <=> [$hood->depths[$b], $observations[$b]->code]);

        return new GraphData(
            $root,
            $depth,
            array_map(static fn (string $id): GraphNodeData => new GraphNodeData(
                $observations[$id]->code,
                $observations[$id]->kind,
                $observations[$id]->name,
                $observations[$id]->author->kind,
                $observations[$id]->review_state,
                $hood->depths[$id],
                count(Neighbourhood::unseen($adjacent, [$id], $hood->depths)),
                $verdicts[$id] ?? [],
                $events[$id] ?? [],
                array_values(array_filter($reach, static fn (ReachData $r): bool => in_array($observations[$id]->code, [$r->host, $r->exposure, $r->software], true))),
            ), $ids),
            array_values($edges->map(static fn (Relationship $r): GraphEdgeData => new GraphEdgeData(
                $r->code,
                $r->type,
                $observations[$r->source_id]->code,
                $observations[$r->target_id]->code,
                $r->start_time?->toIso8601String(),
                $r->stop_time?->toIso8601String(),
                $r->confidence,
                Confidence::label($r->confidence),
                $r->description,
                $r->author->username,
                $r->author->kind,
                $r->review_state,
                $citations[$r->id] ?? [],
            ))->all()),
            $everything->count(),
            $hood->nextHopAdds,
            $available,
            $drawn,
        );
    }

    /** Relationships with no stated times are always in the window. */
    private static function overlaps(Relationship $r, ?CarbonInterface $since, ?CarbonInterface $until): bool
    {
        if ($since !== null && $r->stop_time !== null && $r->stop_time->lt($since)) {
            return false;
        }

        return ! ($until !== null && $r->start_time !== null && $r->start_time->gt($until));
    }

    /**
     * @param  list<string>  $observationIds
     * @param  list<ReviewState>  $allowed
     * @return array<string, list<GraphEventData>> by Observation id, ordered by Clock Skew-applied time
     */
    private function events(Incident $incident, array $observationIds, array $allowed): array
    {
        $links = EventLink::query()->whereIn('observation_id', $observationIds)->get();
        $events = Event::query()->whereIn('id', $links->pluck('event_id')->all())->whereIn('review_state', $allowed)->get();
        $views = [];
        foreach ($this->eventViews->summaries($incident, array_values($events->all())) as $view) {
            $views[$view->code] = $view;
        }
        $byId = $events->keyBy('id');

        $out = [];
        foreach ($links as $link) {
            $event = $byId->get($link->event_id);
            if ($event === null) {
                continue;
            }
            $view = $views[$event->code];
            $out[$link->observation_id][] = new GraphEventData($view->code, $view->title, $view->description, $view->time, $view->review_state, $view->author_kind, $link->role, $view->actor_side, $view->basis);
        }
        foreach ($out as &$list) {
            usort($list, static fn (GraphEventData $a, GraphEventData $b): int => [$a->time, $a->code] <=> [$b->time, $b->code]);
        }

        return $out;
    }

    /**
     * @param  list<string>  $observationIds
     * @return array<string, list<GraphVerdictData>>
     */
    private function verdicts(array $observationIds): array
    {
        $out = [];
        foreach (Verdict::query()->whereIn('observation_id', $observationIds)->with('author')->orderBy('code')->get() as $v) {
            $out[$v->observation_id][] = new GraphVerdictData(
                $v->code,
                $v->verdict,
                $v->review_state,
                $v->confidence,
                Confidence::label($v->confidence),
                $v->author->username,
                $v->author->kind === PrincipalKind::Agent,
            );
        }

        return $out;
    }
}
