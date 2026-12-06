<?php

declare(strict_types=1);

namespace App\Bulk;

use App\Categories\Categories;
use App\Categories\CategorySubject;
use App\Data\BulkResultData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Filters\FilterException;
use App\Http\Requests\BulkSelectionRequest;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\ObservationFilters;
use App\Records\Record;
use App\Tags\TagColour;
use App\Tags\Taggable;
use App\Tags\TaggableFinder;
use App\Tags\Tags;
use App\Timeline\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Tag or Category changes over many records at once: all or none, at most `bulk.max` records, no-ops skipped (ADR 0036). */
final class BulkChanges
{
    public function __construct(private readonly Tags $tags, private readonly Categories $categories, private readonly TaggableFinder $finder) {}

    /**
     * @param  list<string>|null  $codes
     * @return list<Record>
     *
     * @throws ValidationException
     */
    public function select(Incident $incident, ?Taggable $type, ?array $codes, ?string $filter, Principal $principal): array
    {
        $max = BulkSelectionRequest::max();
        if ($codes !== null) {
            if (count($codes) > $max) {
                throw ValidationException::withMessages(['codes' => ["Select at most {$max} records at once; narrow the selection."]]);
            }
            $records = array_map(fn (string $code): Record => $this->finder->find($type ?? Taggable::forCode($code) ?? throw new NotFoundHttpException("No record {$code}"), $incident, $code), $codes);
        } else {
            $records = $this->matching($incident, $type ?? Taggable::Observation, (string) $filter, $max);
        }
        foreach ($records as $record) {
            if ($record instanceof Evidence) {
                EvidenceAccess::requireRead($record, $principal);
            }
        }

        return $records;
    }

    /**
     * @param  list<Record>  $records
     *
     * @throws ValidationException
     */
    public function tag(Incident $incident, array $records, bool $adding, string $name, ?TagColour $colour, Principal $author): BulkResultData
    {
        $changed = $adding
            ? $this->tags->applyMany($incident, $records, $name, $colour, $author)
            : $this->tags->removeMany($incident, $records, $name, $author);

        return self::result($records, $changed);
    }

    /**
     * Only Events and Observations carry a Category; every record must be able to take it or none changes.
     *
     * @param  list<Record>  $records
     *
     * @throws ValidationException
     */
    public function categorise(array $records, ?string $name, Principal $author): BulkResultData
    {
        foreach ($records as $record) {
            if (! $record instanceof Event && ! $record instanceof Observation) {
                throw ValidationException::withMessages(['type' => ['Only Events and Observations have a Category.']]);
            }
        }

        $changed = DB::transaction(function () use ($records, $name, $author): int {
            $changed = 0;
            foreach ($records as $record) {
                $current = $record->getAttribute('category_id');
                $subject = $record instanceof Observation ? CategorySubject::Observation : CategorySubject::Event;
                $kind = $record instanceof Observation ? $record->kind : null;
                $target = $this->categories->resolve($subject, $kind, $name, is_string($current) ? $current : null);
                if ($target === $current) {
                    continue;
                }
                $record->change($record->version, ['category_id' => $target], $author);
                $changed++;
            }

            return $changed;
        });

        return self::result($records, $changed);
    }

    /**
     * @return list<Record>
     *
     * @throws ValidationException
     */
    private function matching(Incident $incident, Taggable $type, string $filter, int $max): array
    {
        if ($type !== Taggable::Observation) {
            throw ValidationException::withMessages(['filter' => ['A filter selects Observations only; list codes for other records.']]);
        }
        $query = Observation::query()->where('incident_id', $incident->id)
            ->when(ObservationFilters::hidesMerged($filter), static fn ($q) => $q->live());
        try {
            ObservationFilters::registry()->apply($query, $filter);
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
        $total = (clone $query)->count();
        if ($total > $max) {
            throw ValidationException::withMessages(['filter' => ["The filter matches {$total} records; at most {$max} can change at once. Narrow the filter."]]);
        }

        return array_values($query->orderBy('position')->get()->all());
    }

    /** @param  list<Record>  $records */
    private static function result(array $records, int $changed): BulkResultData
    {
        return new BulkResultData(count($records), $changed, count($records) - $changed);
    }
}
