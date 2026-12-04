<?php

declare(strict_types=1);

namespace App\Support;

use UnexpectedValueException;

/** Narrows loosely typed database aggregates; a value that is not numeric is a bug, never a silent zero. */
final class Scalar
{
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new UnexpectedValueException('Expected a numeric database value, got '.get_debug_type($value));
    }

    public static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : throw new UnexpectedValueException('Expected a scalar database value, got '.get_debug_type($value));
    }
}
