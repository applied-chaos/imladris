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

    /** The ids of this table's rows that belong to the Incident, as a subquery. */
    public function idsFor(string $incidentId): Builder
    {
        $query = DB::table($this->table)->select('id');

        return $this->parent === null
            ? $query->where($this->column, $incidentId)
            : $query->whereIn($this->column, $this->parent->idsFor($incidentId));
    }
}
