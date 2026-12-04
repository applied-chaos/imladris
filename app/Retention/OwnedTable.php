<?php

declare(strict_types=1);

namespace App\Retention;

use Illuminate\Support\Facades\DB;

/** A table holding rows of one Incident. `$where` is SQL with one `?` per use of the Incident id. */
final readonly class OwnedTable
{
    public function __construct(public string $table, public string $where) {}

    public function delete(string $incidentId): int
    {
        return DB::delete("delete from \"{$this->table}\" where {$this->where}", $this->bindings($incidentId));
    }

    public function count(string $incidentId): int
    {
        return (int) DB::scalar("select count(*) from \"{$this->table}\" where {$this->where}", $this->bindings($incidentId));
    }

    /** @return list<string> */
    private function bindings(string $incidentId): array
    {
        return array_fill(0, substr_count($this->where, '?'), $incidentId);
    }
}
