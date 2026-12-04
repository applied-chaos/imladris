<?php

declare(strict_types=1);

namespace App\Retention;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Finds every table holding an Incident's rows from the schema itself, so a new table is purged without anyone
 * remembering it: a table with `incident_id`, or one that references such a table (custody entries).
 */
final class IncidentTables
{
    /** Tables that mention an Incident but outlive its Purge. */
    private const array KEEP = ['incident_tombstones'];

    /** @return list<OwnedTable> children before the tables they reference */
    public function ordered(): array
    {
        $owned = ['incidents' => 'id = ?'];
        foreach (self::rows("select table_name from information_schema.columns where table_schema = 'public' and column_name = 'incident_id'") as $row) {
            $table = $row['table_name'];
            if (! in_array($table, self::KEEP, true)) {
                $owned[$table] = 'incident_id = ?';
            }
        }

        $foreignKeys = self::rows(<<<'SQL'
            select c.conrelid::regclass::text as child, a.attname as child_column,
                   c.confrelid::regclass::text as parent, pa.attname as parent_column
            from pg_constraint c
            join pg_attribute a on a.attrelid = c.conrelid and a.attnum = c.conkey[1]
            join pg_attribute pa on pa.attrelid = c.confrelid and pa.attnum = c.confkey[1]
            where c.contype = 'f' and array_length(c.conkey, 1) = 1 and c.connamespace = 'public'::regnamespace
            SQL);

        do {
            $grew = false;
            foreach ($foreignKeys as $fk) {
                if (isset($owned[$fk['parent']]) && ! isset($owned[$fk['child']]) && ! in_array($fk['child'], self::KEEP, true)) {
                    [$child, $column, $parent, $parentColumn] = [$fk['child'], $fk['child_column'], $fk['parent'], $fk['parent_column']];
                    $owned[$child] = "\"{$column}\" in (select \"{$parentColumn}\" from \"{$parent}\" where {$owned[$parent]})";
                    $grew = true;
                }
            }
        } while ($grew);

        /** @var array<string, array<string, true>> $blockedBy */
        $blockedBy = array_fill_keys(array_keys($owned), []);
        foreach ($foreignKeys as $fk) {
            if (isset($owned[$fk['child']], $owned[$fk['parent']]) && $fk['child'] !== $fk['parent']) {
                $blockedBy[$fk['parent']][$fk['child']] = true;
            }
        }

        $ordered = [];
        while ($blockedBy !== []) {
            $ready = array_keys(array_filter($blockedBy, static fn (array $children): bool => $children === []));
            if ($ready === []) {
                throw new LogicException('Foreign keys between Incident tables form a cycle: '.implode(', ', array_keys($blockedBy)));
            }
            foreach ($ready as $table) {
                $ordered[] = new OwnedTable($table, $owned[$table]);
                unset($blockedBy[$table]);
            }
            foreach ($blockedBy as $table => $children) {
                $blockedBy[$table] = array_diff_key($children, array_flip($ready));
            }
        }

        return $ordered;
    }

    /**
     * @param  literal-string  $sql
     * @return list<array<string, string>>
     */
    private static function rows(string $sql): array
    {
        $rows = [];
        foreach (DB::select($sql) as $row) {
            $out = [];
            foreach ((array) $row as $key => $value) {
                assert(is_string($value), "{$key} is not a string");
                $out[(string) $key] = $value;
            }
            $rows[] = $out;
        }

        return $rows;
    }
}
