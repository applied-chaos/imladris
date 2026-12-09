<?php

declare(strict_types=1);

namespace App\Incidents;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A table whose rows belong to one Incident, directly by a column or through a parent table's rows. */
final readonly class OwnedTable
{
    private function __construct(public string $table, private string $column, private ?self $parent) {}

    /** Rows that carry the Incident's id in `$column`. */
    public static function direct(string $table, string $column = 'incident_id'): self
    {
        return new self($table, $column, null);
    }

    /** Rows whose `$column` points at a row of an owned `$parent` table. */
    public static function through(string $table, string $column, self $parent): self
    {
        return new self($table, $column, $parent);
    }

    /**
     * The ids of this table's rows that belong to any of the Incidents, as a subquery.
     *
     * @param  list<string>  $incidentIds
     */
    public function idsFor(array $incidentIds): Builder
    {
        $query = DB::table($this->table)->select('id');

        return $this->parent === null
            ? $query->whereIn($this->column, $incidentIds)
            : $query->whereIn($this->column, $this->parent->idsFor($incidentIds));
    }

    /**
     * The Incident each of these rows belongs to (row id to Incident id); rows that belong to none are left out.
     *
     * @param  list<string>  $rowIds
     * @return array<string, string>
     */
    public function incidentsOf(array $rowIds): array
    {
        if ($rowIds === []) {
            return [];
        }

        $owners = DB::table($this->table)->whereIn('id', $rowIds)->pluck($this->column, 'id')->filter(static fn (mixed $owner): bool => is_string($owner));
        $parents = $this->parent?->incidentsOf(array_values($owners->unique()->all()));
        $found = [];
        foreach ($owners as $id => $owner) {
            $incident = $parents === null ? $owner : ($parents[$owner] ?? null);
            if (is_string($incident)) {
                $found[(string) $id] = $incident;
            }
        }

        return $found;
    }
}
