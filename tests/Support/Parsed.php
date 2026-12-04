<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Typed reads from decoded JSON, so Larastan can follow what tests assert on. */
final class Parsed
{
    /** @param array<array-key, mixed> $row */
    public static function str(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        assert(is_string($value), "{$key} is not a string");

        return $value;
    }

    /** @param array<array-key, mixed> $row */
    public static function int(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        assert(is_int($value), "{$key} is not an int");

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    public static function map(array $row, string $key): array
    {
        $value = $row[$key] ?? null;
        assert(is_array($value), "{$key} is not an object");

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return list<array<string, mixed>>
     */
    public static function rows(array $row, string $key): array
    {
        $value = $row[$key] ?? null;
        assert(is_array($value) && array_is_list($value), "{$key} is not a list");

        /** @var list<array<string, mixed>> $value */
        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return list<int>
     */
    public static function ints(array $row, string $key): array
    {
        $value = $row[$key] ?? null;
        assert(is_array($value) && array_is_list($value), "{$key} is not a list");

        /** @var list<int> $value */
        return $value;
    }

    /**
     * The `after` snapshot of the latest audit row for a record.
     *
     * @return array<string, mixed>
     */
    public static function lastAudit(string $table, string $id): array
    {
        $after = DB::table('audit_log')->where('entity_type', $table)->where('entity_id', $id)->orderByDesc('sequence')->value('after');
        assert(is_string($after));

        return self::decode($after);
    }

    /** @return array<string, mixed> */
    public static function decode(string $json): array
    {
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        assert(is_array($decoded));

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
