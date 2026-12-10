<?php

declare(strict_types=1);

namespace App\Observations;

use stdClass;

/** One JSON text per value, whatever order the keys arrived in, so equal content hashes equal and stored text is stable. */
final class Canonical
{
    public static function encode(mixed $value): string
    {
        return json_encode(self::normalise($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function normalise(mixed $value): mixed
    {
        if ($value instanceof stdClass || (is_array($value) && ! array_is_list($value))) {
            $map = (array) $value;
            ksort($map, SORT_STRING);

            return (object) array_map(self::normalise(...), $map);
        }
        if (is_array($value)) {
            return array_map(self::normalise(...), $value);
        }

        return $value;
    }
}
