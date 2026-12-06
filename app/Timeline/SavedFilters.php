<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\SavedFilterData;
use App\Data\TimelineFilterData;
use App\Filters\FilterList;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\StaleRecord;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Named filters for every list, shared by the Incident's members. Names are unique ignoring case within a list. */
final class SavedFilters
{
    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $id): SavedFilter
    {
        return SavedFilter::query()->where('incident_id', $incident->id)->whereKey($id)->first() ?? throw new NotFoundHttpException('Saved filter not found');
    }

    /** @return list<SavedFilter> */
    public function all(Incident $incident, FilterList $list): array
    {
        return array_values(SavedFilter::query()->with('author')->where('incident_id', $incident->id)->where('list', $list->value)->orderByRaw('lower(name)')->get()->all());
    }

    /**
     * @param  list<string>  $columns
     *
     * @throws ConflictHttpException
     */
    public function save(Incident $incident, FilterList $list, string $name, ?TimelineFilter $filter, ?string $query, array $columns, Principal $author): SavedFilter
    {
        return DB::transaction(function () use ($incident, $list, $name, $filter, $query, $columns, $author): SavedFilter {
            $this->ensureNameFree($incident, $list, $name, null);

            return SavedFilter::query()->create([
                'incident_id' => $incident->id,
                'list' => $list,
                'name' => $name,
                'filters' => $filter?->toArray(),
                'query' => $query,
                'columns' => $columns,
                'author_id' => $author->id,
            ]);
        });
    }

    /**
     * @param  list<string>  $columns
     *
     * @throws StaleRecord
     * @throws ConflictHttpException
     */
    public function replace(SavedFilter $saved, int $version, string $name, ?TimelineFilter $filter, ?string $query, array $columns, Principal $author): SavedFilter
    {
        return DB::transaction(function () use ($saved, $version, $name, $filter, $query, $columns, $author): SavedFilter {
            $this->ensureNameFree(Incident::query()->findOrFail($saved->incident_id), $saved->list, $name, $saved->id);

            return $saved->change($version, ['name' => $name, 'filters' => $filter?->toArray(), 'query' => $query, 'columns' => $columns], $author);
        });
    }

    /** @throws StaleRecord */
    public function delete(SavedFilter $saved, int $version, Principal $author): void
    {
        $saved->tombstone($version, $author);
    }

    public function view(SavedFilter $saved): SavedFilterData
    {
        $saved->loadMissing('author');

        return new SavedFilterData(
            $saved->id,
            $saved->name,
            $saved->list,
            $saved->filters === null ? null : TimelineFilterData::fromFilter(TimelineFilter::fromInput($saved->filters)),
            $saved->query,
            $saved->columns,
            $saved->author->username,
            $saved->updated_at->toIso8601ZuluString(),
            $saved->version,
        );
    }

    /** @throws ConflictHttpException */
    private function ensureNameFree(Incident $incident, FilterList $list, string $name, ?string $except): void
    {
        Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
        $taken = SavedFilter::query()->where('incident_id', $incident->id)->where('list', $list->value)->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except !== null, static fn ($q) => $q->where('id', '!=', $except))->exists();
        if ($taken) {
            throw new ConflictHttpException("A saved filter named {$name} already exists.");
        }
    }
}
