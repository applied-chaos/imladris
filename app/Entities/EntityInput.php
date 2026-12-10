<?php

declare(strict_types=1);

namespace App\Entities;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * The boundary where an Entity's JSON becomes an `EntityPayload`: field rules, cross-field checks and the parse. Shared by
 * the single-Entity requests and, item by item, by the bulk import (whose items fail alone, not the whole request).
 */
final class EntityInput
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(EntityKind::class)],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'identifiers' => ['required', 'array', 'min:1', 'max:100'],
            'identifiers.*' => ['array'],
            'identifiers.*.namespace' => ['required', Rule::enum(IdentifierNamespace::class)],
            'identifiers.*.value' => ['required', 'string', 'max:255'],
            'identifiers.*.valid_from' => ['nullable', 'date'],
            'identifiers.*.valid_to' => ['nullable', 'date'],
            'identifiers.*.source' => ['required', 'string', 'max:200'],
        ];
    }

    /** Adds the checks a single rule cannot express; they run only when the field rules passed. */
    public static function check(Validator $validator): void
    {
        $validator->after(static function (ValidationValidator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $rows = self::rows($validator->getData());
            $parsed = [];
            foreach ($rows as $i => $row) {
                $namespace = IdentifierNamespace::from(self::string($row, 'namespace'));
                if ($namespace->normalise(self::string($row, 'value')) === null) {
                    $validator->errors()->add("identifiers.{$i}.value", "Not a valid {$namespace->value}.");

                    continue;
                }
                $from = self::time($row, 'valid_from');
                $to = self::time($row, 'valid_to');
                if ($from !== null && $to !== null && ! $from->lessThan($to)) {
                    $validator->errors()->add("identifiers.{$i}.valid_to", 'The window must end after it begins.');

                    continue;
                }
                $identifier = self::identifier($row);
                foreach ($parsed as $j => $earlier) {
                    if ($earlier->namespace === $identifier->namespace && $earlier->value === $identifier->value && $earlier->overlaps($identifier)) {
                        $validator->errors()->add("identifiers.{$i}.value", "Overlaps identifier {$j} of this Entity: the same name cannot be listed twice over the same period.");
                    }
                }
                $parsed[$i] = $identifier;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $validated  input that passed `rules()` and `check()`, scoped to the Entity
     */
    public static function payload(array $validated): EntityPayload
    {
        $kind = $validated['kind'];
        $name = $validated['name'];
        $description = $validated['description'] ?? null;
        assert(is_string($kind) && is_string($name) && ($description === null || is_string($description)));

        return new EntityPayload(
            EntityKind::from($kind),
            trim($name),
            is_string($description) && trim($description) !== '' ? trim($description) : null,
            array_values(array_map(self::identifier(...), self::rows($validated))),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, array<string, mixed>>
     */
    private static function rows(array $data): array
    {
        $rows = $data['identifiers'] ?? [];
        assert(is_array($rows));

        /** @var array<array-key, array<string, mixed>> $rows */
        return $rows;
    }

    /** @param array<string, mixed> $row */
    private static function identifier(array $row): EntityIdentifier
    {
        $namespace = IdentifierNamespace::from(self::string($row, 'namespace'));
        $value = $namespace->normalise(self::string($row, 'value'));
        assert($value !== null);

        return new EntityIdentifier($namespace, $value, self::time($row, 'valid_from'), self::time($row, 'valid_to'), trim(self::string($row, 'source')));
    }

    /** @param array<string, mixed> $row */
    private static function string(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        assert(is_string($value));

        return $value;
    }

    /**
     * A time without an offset is UTC.
     *
     * @param  array<string, mixed>  $row
     */
    private static function time(array $row, string $key): ?CarbonImmutable
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC') : null;
    }
}
