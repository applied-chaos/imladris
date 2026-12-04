<?php

declare(strict_types=1);

namespace App\Records;

/** Narrows decoded JSON (`mixed`) to string-keyed objects without trusting a docblock. */
final class Json
{
    /** @return array<string, mixed>|null null when the value is not an object (a list or a scalar) */
    public static function object(mixed $value): ?array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return null;
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[(string) $key] = $item;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> the objects among the list's items, in order */
    public static function objects(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $object = self::object($item);
            if ($object !== null) {
                $out[] = $object;
            }
        }

        return $out;
    }
}
