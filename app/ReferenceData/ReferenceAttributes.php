<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Illuminate\Validation\ValidationException;

/** The per-kind facts of an item, kept in `details`. */
final class ReferenceAttributes
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $prefix): array
    {
        $strings = ['sometimes', 'nullable', 'array'];

        return [
            "{$prefix}attributes" => ['sometimes', 'nullable', 'array'],
            "{$prefix}attributes.aliases" => $strings,
            "{$prefix}attributes.aliases.*" => ['string', 'max:255'],
            "{$prefix}attributes.motivation" => ['sometimes', 'nullable', 'string', 'max:255'],
            "{$prefix}attributes.threat_actor_types" => $strings,
            "{$prefix}attributes.threat_actor_types.*" => ['string', 'max:255'],
            "{$prefix}attributes.tactics" => $strings,
            "{$prefix}attributes.tactics.*" => ['string', 'max:255'],
            "{$prefix}attributes.platforms" => $strings,
            "{$prefix}attributes.platforms.*" => ['string', 'max:255'],
            "{$prefix}attributes.is_family" => ['sometimes', 'nullable', 'boolean'],
            "{$prefix}attributes.malware_types" => $strings,
            "{$prefix}attributes.malware_types.*" => ['string', 'max:255'],
            "{$prefix}attributes.tool_types" => $strings,
            "{$prefix}attributes.tool_types.*" => ['string', 'max:255'],
            "{$prefix}attributes.products" => $strings,
            "{$prefix}attributes.products.*" => ['string', 'max:255'],
            "{$prefix}attributes.cvss_score" => ['sometimes', 'nullable', 'numeric', 'between:0,10'],
            "{$prefix}attributes.published" => ['sometimes', 'nullable', 'string', 'max:64'],
            "{$prefix}attributes.external_references" => $strings,
            "{$prefix}attributes.external_references.*" => ['array:source,external_id,url,description'],
            "{$prefix}attributes.external_references.*.source" => ['required', 'string', 'max:255'],
            "{$prefix}attributes.external_references.*.external_id" => ['sometimes', 'nullable', 'string', 'max:255'],
            "{$prefix}attributes.external_references.*.url" => ['sometimes', 'nullable', 'string', 'max:2000'],
            "{$prefix}attributes.external_references.*.description" => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Drops nulls; what is left replaces stored values key by key.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function clean(array $attributes): array
    {
        $clean = [];
        foreach ($attributes as $key => $value) {
            if ($value !== null) {
                $clean[(string) $key] = $value;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public static function assertFit(RefKind $kind, array $attributes, string $field): void
    {
        $foreign = array_values(array_diff(array_keys($attributes), $kind->attributeKeys()));
        if ($foreign !== []) {
            throw ValidationException::withMessages([$field => ['A '.$kind->value.' has no '.implode(', ', $foreign)]]);
        }
    }

    /**
     * Equal as stored: PostgreSQL's jsonb reorders object keys, so key order must not count.
     *
     * @param  array<array-key, mixed>  $a
     * @param  array<array-key, mixed>  $b
     */
    public static function same(array $a, array $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::canonical(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
