<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Draft;
use App\Observations\Drafts;
use App\Observations\Kind;
use App\Observations\Observation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Observations that point at the absorbed one (Services, Files, Mutexes and Registry Keys on a Host, Exposures on a Host or Service) are
 * pointed at the survivor instead. One that would then duplicate an Observation the survivor already has merges into it.
 */
abstract class ReferrersParticipant implements MergeParticipant
{
    /** @param list<Kind> $referrers */
    public function __construct(private readonly array $referrers, private readonly string $field) {}

    public function collisions(MergePair $pair): array
    {
        $collisions = [];
        foreach ($this->children($pair) as $child) {
            $twin = $this->twin($pair, $child);
            if ($twin !== null) {
                $collisions[] = ['absorbed' => $child->code, 'survivor' => $twin->code];
            }
        }

        return $collisions;
    }

    public function count(MergePair $pair): int
    {
        return $this->children($pair)->count();
    }

    public function proposed(MergePair $pair): array
    {
        return [];
    }

    public function move(MergePair $pair): array
    {
        $redirected = [];
        $merged = [];
        foreach ($this->children($pair) as $child) {
            $child = $child->fresh();
            if ($child === null || $child->merged_into_id !== null) {
                continue;
            }
            $twin = $this->twin($pair, $child);
            if ($twin === null) {
                $this->point($child, $pair->survivor, $pair);
                $redirected[] = $child->id;
            } else {
                $merged[] = $pair->merger->mergeInto($pair->incident, $child, $twin, $pair->merger->keepSurvivor($twin, $child), $pair->citations, $pair->author)->id;
            }
        }

        return ['redirected' => $redirected, 'merged' => $merged];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        foreach (array_reverse(self::ids($stored['merged'] ?? [])) as $id) {
            $pair->merger->reverseById($pair->incident, $id, $pair->author);
        }
        foreach (self::ids($stored['redirected'] ?? []) as $id) {
            $this->point(Observation::query()->findOrFail($id), $pair->absorbed, $pair);
        }
    }

    /** @return Collection<int, Observation> */
    private function children(MergePair $pair): Collection
    {
        return Observation::query()->live()->where('incident_id', $pair->incident->id)
            ->whereIn('kind', array_map(static fn (Kind $kind): string => $kind->value, $this->referrers))
            ->where("{$this->field}_id", $pair->absorbed->id)->orderBy('code')->get();
    }

    private function point(Observation $child, Observation $at, MergePair $pair): void
    {
        $draft = $this->rehomed($child, $at);
        $child->change($child->version, $draft->columns(), $pair->author);
    }

    private function twin(MergePair $pair, Observation $child): ?Observation
    {
        $key = $this->rehomed($child, $pair->survivor)->key;

        return Observation::query()->live()->where('incident_id', $pair->incident->id)
            ->where('kind', $child->kind)->where('natural_key', $key)->where('id', '!=', $child->id)->first();
    }

    private function rehomed(Observation $child, Observation $at): Draft
    {
        return app(Drafts::class)->rehome(
            $child,
            $this->field === 'host' ? $at : $child->host,
            $this->field === 'target' ? $at : $child->target,
            $child->referenceIds(),
        );
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
