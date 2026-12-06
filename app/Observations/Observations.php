<?php

declare(strict_types=1);

namespace App\Observations;

use App\Categories\Categories;
use App\Categories\CategorySubject;
use App\Http\CodedConflict;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Nvd\NvdVulnerabilities;
use App\Records\Codes;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording and editing Observations. */
final class Observations
{
    public function __construct(private readonly Drafts $drafts, private readonly NvdVulnerabilities $nvd, private readonly Categories $categories) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code, bool $tombstones = false): Observation
    {
        return Observation::query()->where('incident_id', $incident->id)->where('code', $code)
            ->when(! $tombstones, static fn ($q) => $q->live())
            ->first() ?? throw new NotFoundHttpException('Observation not found');
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function record(Incident $incident, Kind $kind, array $attributes, Principal $author): Observation
    {
        $category = self::takeCategory($attributes);
        $this->ensureCve($kind, $attributes, $author);
        try {
            return DB::transaction(function () use ($incident, $kind, $attributes, $author, $category): Observation {
                $categoryId = $category === false ? null : $this->categories->resolve(CategorySubject::Observation, $kind, $category, null);
                $draft = $this->drafts->make($incident, $kind, $attributes);
                $this->ensureKeyFree($incident, $kind, $draft->key, null);

                return Observation::query()->create([
                    ...$draft->columns(),
                    'category_id' => $categoryId,
                    'incident_id' => $incident->id,
                    'kind' => $kind,
                    'code' => Codes::next($incident, $kind->prefix(), 'observations'),
                    'review_state' => ReviewState::initialFor($author),
                    'author_id' => $author->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Already recorded in this Incident.');
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function edit(Incident $incident, Observation $observation, int $version, array $changes, Principal $author): Observation
    {
        if ($observation->merged_into_id !== null) {
            throw new CodedConflict("{$observation->code} was merged into {$observation->mergedInto?->code}; edit the survivor.", array_values(array_filter([$observation->code, $observation->mergedInto?->code])));
        }
        if ($observation->version !== $version) {
            throw new StaleRecord($observation);
        }
        $category = self::takeCategory($changes);
        $this->ensureCve($observation->kind, $changes, $author);

        try {
            return DB::transaction(function () use ($incident, $observation, $version, $changes, $author, $category): Observation {
                $columns = $category === false ? [] : ['category_id' => $this->categories->resolve(CategorySubject::Observation, $observation->kind, $category, $observation->category_id)];
                $draft = $this->drafts->make($incident, $observation->kind, [...$observation->facts(), ...$changes], $observation);
                $this->ensureKeyFree($incident, $observation->kind, $draft->key, $observation->id);

                return $observation->change($version, [...$draft->columns(), ...$columns], $author);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Already recorded in this Incident.');
        }
    }

    /**
     * Removes `category` from the submitted attributes: its name, null to clear, or false when it was not sent.
     *
     * @param  array<string, mixed>  $attributes
     */
    private static function takeCategory(array &$attributes): string|false|null
    {
        if (! array_key_exists('category', $attributes)) {
            return false;
        }
        $name = $attributes['category'];
        unset($attributes['category']);

        return is_string($name) ? $name : null;
    }

    /**
     * An Exposure naming a CVE needs its Vulnerability item (ADR 0035); fetched before the transaction so no outside call happens inside it.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private function ensureCve(Kind $kind, array $attributes, Principal $author): void
    {
        $cve = $attributes['vulnerability'] ?? null;
        if ($kind === Kind::Exposure && is_string($cve) && $cve !== '') {
            $this->nvd->ensureIfCve($cve, $author, 'vulnerability');
        }
    }

    /**
     * Refuses a key held by a live Observation or by a Merge tombstone (so reversing that Merge stays possible).
     * `$otherThan` may take over its own values and those of Observations merged into it.
     *
     * @throws ConflictHttpException
     */
    public function ensureKeyFree(Incident $incident, Kind $kind, string $key, ?string $otherThan): void
    {
        $query = Observation::query()->where('incident_id', $incident->id)->where('kind', $kind)->where('natural_key', $key)
            ->when($otherThan !== null, static fn ($q) => $q->where('id', '!=', $otherThan));

        $live = (clone $query)->live()->value('code');
        if (is_string($live)) {
            throw new CodedConflict("Already recorded in this Incident as {$live}.", [$live]);
        }

        $tombstone = (clone $query)->whereNotNull('merged_into_id')
            ->when($otherThan !== null, static fn ($q) => $q->where('merged_into_id', '!=', $otherThan))
            ->with('mergedInto')->first();
        if ($tombstone !== null) {
            throw new CodedConflict("Already recorded in this Incident as {$tombstone->code}, merged into {$tombstone->mergedInto?->code}.", array_values(array_filter([$tombstone->code, $tombstone->mergedInto?->code])));
        }
    }
}
