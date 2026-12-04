<?php

declare(strict_types=1);

namespace App\Stix;

use Ramsey\Uuid\Uuid;

/** Deterministic STIX identifiers: the same input always names the same object. */
final class Ids
{
    /** The namespace STIX 2.1 fixes for the UUIDv5 ids of observables and the objects with a defined contributing set. */
    public const string STIX_NAMESPACE = '00abedb4-aa42-466c-9c01-fed23315a9b7';

    /** @param array<string, mixed> $contributing the properties that identify the object, as STIX defines them */
    public static function standard(string $type, array $contributing): string
    {
        return $type.'--'.Uuid::uuid5(self::STIX_NAMESPACE, self::canonical($contributing))->toString();
    }

    /** For objects STIX gives no contributing set: scoped by what makes them the same thing in imladris. */
    public static function own(string $type, string $key): string
    {
        return $type.'--'.Uuid::uuid5(self::namespace(), "{$type}|{$key}")->toString();
    }

    public static function namespace(): string
    {
        return Uuid::uuid5(self::STIX_NAMESPACE, 'imladris')->toString();
    }

    /** JSON with sorted keys and no insignificant whitespace (the shape RFC 8785 asks for, for the values we hash). */
    public static function canonical(mixed $value): string
    {
        return json_encode(self::sorted($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::sorted(...), $value);
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
