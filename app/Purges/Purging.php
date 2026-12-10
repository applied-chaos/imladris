<?php

declare(strict_types=1);

namespace App\Purges;

use Illuminate\Support\Facades\DB;
use stdClass;

/** The only way to lift the database's insert-only and immutability triggers: a transaction that sets `imladris.purge` and unsets it. */
final class Purging
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function within(callable $work): mixed
    {
        return DB::transaction(static function () use ($work): mixed {
            DB::statement("select set_config('imladris.purge', 'on', true)");
            try {
                return $work();
            } finally {
                // Local settings last until the outermost transaction ends, which may be well after this savepoint.
                DB::statement("select set_config('imladris.purge', 'off', true)");
            }
        });
    }

    /**
     * Blank the before/after content of earlier audit rows about these records (ADR 0048's one exception to append-only).
     *
     * @param  list<string>  $ids
     */
    public static function clearAuditContent(string $entityType, array $ids): int
    {
        $cleared = 0;
        foreach (array_chunk($ids, 1000) as $chunk) {
            $row = DB::selectOne('select purge_audit_content(?, ?::uuid[]) as cleared', [$entityType, '{'.implode(',', $chunk).'}']);
            assert($row instanceof stdClass && is_numeric($row->cleared));
            $cleared += (int) $row->cleared;
        }

        return $cleared;
    }
}
