<?php

declare(strict_types=1);

namespace App\Records;

use App\Support\Scalar;

/** Reading raw `audit_log` rows: the decoding the Observation and Finding histories share. */
final class AuditRows
{
    /**
     * A snapshot column as an array; json columns a record stores as strings are decoded too.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($decoded)) {
            return [];
        }
        foreach (['details', 'changed', 'moved'] as $column) {
            if (is_string($decoded[$column] ?? null)) {
                $decoded[$column] = json_decode($decoded[$column], true);
            }
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    public static function int(mixed $value): int
    {
        return Scalar::int($value);
    }
}
