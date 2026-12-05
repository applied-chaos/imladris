<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Drafts;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationReference;
use Illuminate\Database\Eloquent\Collection;

/**
 * Observations whose typed references (`observation_references`) point at the absorbed one point at the survivor
 * instead. One that would then duplicate an Observation the survivor already has merges into it. The snapshot keeps each
 * redirected referrer's reference map, so `restore()` puts every row back exactly.
 */
final class ReferencesParticipant implements MergeParticipant
{
    public function name(): string
    {
        return 'typed_references';
    }

    public function label(): string
    {
        return 'Observations that reference it';
    }

    /** @return list<Kind> only the kinds some definition declares a typed reference to */
    public function kinds(): array
    {
        $targets = [];
        foreach (Kind::cases() as $kind) {
            foreach ($kind->definition()->rowReferences() as $reference) {
                array_push($targets, ...$reference->kinds);
            }
        }

        return array_values(array_unique($targets, SORT_REGULAR));
    }

    public function order(): int
    {
        return 25;
    }

    public function count(MergePair $pair): int
    {
        return $this->referrers($pair)->count();
    }

    public function collisions(MergePair $pair): array
    {
        $collisions = [];
        foreach ($this->referrers($pair) as $referrer) {
            $twin = $this->twin($pair, $referrer);
            if ($twin !== null) {
                $collisions[] = ['absorbed' => $referrer->code, 'survivor' => $twin->code];
            }
        }

        return $collisions;
    }

    public function proposed(MergePair $pair): array
    {
        return [];
    }

    public function move(MergePair $pair): array
    {
        $redirected = [];
        $merged = [];
        foreach ($this->referrers($pair) as $referrer) {
            $twin = $this->twin($pair, $referrer);
            if ($twin === null) {
                $redirected[$referrer->id] = $referrer->referenceIds();
                $this->point($referrer, $this->repointed($pair, $referrer), $pair);
            } else {
                $merged[] = $pair->merger->mergeInto($pair->incident, $referrer, $twin, $pair->merger->keepSurvivor($twin, $referrer), $pair->citations, $pair->author)->id;
            }
        }

        return ['redirected' => $redirected, 'merged' => $merged];
    }

    public function restore(MergePair $pair, array $stored): void
    {
        $merged = $stored['merged'] ?? [];
        foreach (array_reverse(is_array($merged) ? array_values(array_filter($merged, is_string(...))) : []) as $id) {
            $pair->merger->reverseById($pair->incident, $id, $pair->author);
        }
        $redirected = $stored['redirected'] ?? [];
        foreach (is_array($redirected) ? $redirected : [] as $id => $before) {
            $this->point(Observation::query()->findOrFail((string) $id), self::map($before), $pair);
        }
    }

    /** @return Collection<int, Observation> */
    private function referrers(MergePair $pair): Collection
    {
        $ids = ObservationReference::query()->where('referenced_id', $pair->absorbed->id)->pluck('observation_id');

        return Observation::query()->live()->where('incident_id', $pair->incident->id)->whereKey($ids)->orderBy('code')->get();
    }

    /**
     * The referrer's references with the absorbed Observation swapped for the survivor, a repeat in a list dropped and
     * a reference to the referrer itself (the survivor referencing the absorbed one) removed.
     *
     * @return array<string, string|list<string>|null>
     */
    private function repointed(MergePair $pair, Observation $referrer): array
    {
        $swap = static fn (string $id): ?string => match (true) {
            $id === $pair->absorbed->id && $pair->survivor->id === $referrer->id => null,
            $id === $pair->absorbed->id => $pair->survivor->id,
            default => $id,
        };
        $ids = [];
        foreach ($referrer->referenceIds() as $field => $value) {
            $ids[$field] = is_array($value)
                ? array_values(array_unique(array_filter(array_map($swap, $value), is_string(...))))
                : ($value === null ? null : $swap($value));
        }

        return $ids;
    }

    /** @param array<string, string|list<string>|null> $references */
    private function point(Observation $referrer, array $references, MergePair $pair): void
    {
        $draft = app(Drafts::class)->rehome($referrer, $referrer->host, $referrer->target, $references);
        $referrer->change($referrer->version, $draft->columns(), $pair->author);
    }

    private function twin(MergePair $pair, Observation $referrer): ?Observation
    {
        $key = app(Drafts::class)->rehome($referrer, $referrer->host, $referrer->target, $this->repointed($pair, $referrer))->key;

        return Observation::query()->live()->where('incident_id', $pair->incident->id)
            ->where('kind', $referrer->kind)->where('natural_key', $key)->where('id', '!=', $referrer->id)->first();
    }

    /** @return array<string, string|list<string>|null> */
    private static function map(mixed $stored): array
    {
        $map = [];
        foreach (is_array($stored) ? $stored : [] as $field => $value) {
            $map[(string) $field] = is_array($value) ? array_values(array_filter($value, is_string(...))) : (is_string($value) ? $value : null);
        }

        return $map;
    }
}
