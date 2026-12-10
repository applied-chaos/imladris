<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\ActionData;
use App\Data\ActionRevisionData;
use App\Data\ActionTargetData;
use App\Data\ObservationData;
use App\Entities\Entity;
use App\Models\Principal;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationVisibility;
use Illuminate\Support\Collection;

/**
 * Turns Actions into their API shapes with one query per kind of thing they point at, however many there are. Make one per
 * request (it holds the viewer's Observation visibility and a `SkewLookup`); never keep it in a singleton.
 */
final class ActionPresenter
{
    private readonly ObservationVisibility $visibility;

    private readonly SkewLookup $skew;

    private function __construct(Principal $viewer)
    {
        $this->visibility = ObservationVisibility::of($viewer);
        $this->skew = new SkewLookup;
    }

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    /**
     * The Actions at their current Revision.
     *
     * @param  iterable<Action>  $actions
     * @return list<ActionData>
     */
    public function current(iterable $actions): array
    {
        $pairs = [];
        foreach ($actions as $action) {
            $action->loadMissing(['current.author', 'incident']);
            $current = $action->current;
            assert($current instanceof ActionRevision);
            $pairs[] = [$action, $current];
        }

        return $this->present($pairs);
    }

    /** The Action as it stood at `$revision`, which must have its `author` loaded. */
    public function at(Action $action, ActionRevision $revision): ActionData
    {
        $action->loadMissing('incident');

        return $this->present([[$action, $revision]])[0];
    }

    /**
     * @param  iterable<ActionRevision>  $revisions
     * @return list<ActionRevisionData>
     */
    public function revisions(iterable $revisions): array
    {
        $revisions = [...$revisions];
        $payloads = array_map(static fn (ActionRevision $r): ActionPayload => $r->typed(), $revisions);
        $entities = $this->entities(array_merge([], ...array_map(static fn (ActionPayload $p): array => $p->targets, $payloads)));
        $observations = $this->observationReferences(array_merge([], ...array_map(static fn (ActionPayload $p): array => $p->supporting, $payloads)));

        return array_map(static function (ActionRevision $revision, ActionPayload $p) use ($entities, $observations): ActionRevisionData {
            $revision->loadMissing('author');

            return new ActionRevisionData(
                $revision->id,
                $revision->number,
                $revision->recorded_at->toIso8601String(),
                $revision->author->username,
                $revision->agent_run_id,
                $revision->reason,
                $p->summary,
                $p->actor,
                $p->purpose,
                $p->status,
                $p->outcome,
                $p->earliest?->toIso8601String(),
                $p->latest?->toIso8601String(),
                $p->sourceTimestamp,
                array_map(static fn (string $id): string => ($entity = $entities->get($id)) === null ? $id : $entity->reference, $p->targets),
                array_map(static fn (string $id): string => $observations->get($id, $id), $p->supporting),
            );
        }, $revisions, $payloads);
    }

    /**
     * @param  list<array{Action, ActionRevision}>  $pairs
     * @return list<ActionData>
     */
    private function present(array $pairs): array
    {
        $payloads = array_map(static fn (array $pair): ActionPayload => $pair[1]->typed(), $pairs);
        $entities = $this->entities(array_merge([], ...array_map(static fn (ActionPayload $p): array => $p->targets, $payloads)));
        $observations = $this->observations(array_merge([], ...array_map(static fn (ActionPayload $p): array => $p->supporting, $payloads)));

        $data = [];
        foreach ($pairs as $index => [$action, $revision]) {
            $p = $payloads[$index];
            $revision->loadMissing('author');
            $supporting = array_values(array_filter(array_map(static fn (string $id): ?Observation => $observations->get($id), $p->supporting)));
            $shown = array_map(fn (Observation $o): ObservationData => ObservationData::forViewing($o, $this->visibility, false, $this->skew), $supporting);

            $data[] = new ActionData(
                $action->id,
                $action->reference,
                $action->incident_id,
                $action->incident->reference,
                $p->summary,
                $p->actor,
                $p->purpose,
                $p->status,
                $p->status->next(),
                $p->outcome,
                $p->earliest?->toIso8601String(),
                $p->latest?->toIso8601String(),
                $p->sourceTimestamp,
                array_values(array_filter(array_map(static function (string $id) use ($entities): ?ActionTargetData {
                    $entity = $entities->get($id);
                    $payload = $entity?->current?->typed();

                    return $entity === null || $payload === null ? null : new ActionTargetData($entity->id, $entity->reference, $payload->name, $payload->kind);
                }, array_map(static fn (string $id): string => $entities->get($id)->merged_into ?? $id, $p->targets)))),
                $shown,
                $p->status === ActionStatus::Verified && $supporting !== [] && array_all($supporting, static fn (Observation $o): bool => $o->retraction !== null || $o->purged_at !== null),
                $revision->id,
                $revision->number,
                $revision->recorded_at->toIso8601String(),
                $revision->author->username,
                $revision->agent_run_id,
                $revision->reason,
                $action->created_at->toIso8601String(),
            );
        }

        return $data;
    }

    /**
     * Entities by id, each with its current Revision, and the Entity any of them was merged into loaded too.
     *
     * @param  list<string>  $ids
     * @return Collection<string, Entity>
     */
    private function entities(array $ids): Collection
    {
        $found = Entity::query()->whereIn('id', array_unique($ids))->get();
        $survivors = Entity::query()->with('current')->whereIn('id', $found->pluck('merged_into')->filter()->unique()->all())->get();
        $withCurrent = Entity::query()->with('current')->whereIn('id', $found->pluck('id')->all())->get();

        return $withCurrent->concat($survivors)->keyBy('id');
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, Observation>
     */
    private function observations(array $ids): Collection
    {
        return $this->visibility->scope(Observation::query())->with(ObservationData::RELATIONS)->whereIn('observations.id', array_unique($ids))->get()->keyBy('id');
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, string> references by id
     */
    private function observationReferences(array $ids): Collection
    {
        return Observation::query()->whereIn('id', array_unique($ids))->get()->mapWithKeys(static fn (Observation $o): array => [$o->id => $o->reference]);
    }
}
