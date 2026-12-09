<?php

declare(strict_types=1);

namespace App\Estate;

use BackedEnum;

/**
 * What every State Assertion of one type visible to one caller says, by canonical subject (an Entity, or a Vulnerability Instance) and
 * dimension: the `current` reading (the latest accepted and reviewed one, none means `unknown`) and the `pending` proposals shown
 * apart (ADR 0045). A dimension is a `StateDimension` or a `VulnerabilityDimension`.
 */
final readonly class EstateReadings
{
    /**
     * @param  array<string, array<string, StateReading>>  $current  by subject id, then dimension
     * @param  array<string, array<string, list<StateReading>>>  $pending  by subject id, then dimension, newest first
     */
    public function __construct(private array $current, private array $pending) {}

    public function current(string $subjectId, BackedEnum $dimension): ?StateReading
    {
        return $this->current[$subjectId][$dimension->value] ?? null;
    }

    /** @return list<StateReading> */
    public function pending(string $subjectId, BackedEnum $dimension): array
    {
        return $this->pending[$subjectId][$dimension->value] ?? [];
    }

    public function value(string $subjectId, BackedEnum $dimension): StateValue
    {
        return $this->current($subjectId, $dimension)->value ?? StateValue::Unknown;
    }

    public function hasPending(string $subjectId): bool
    {
        return array_any($this->pending[$subjectId] ?? [], static fn (array $readings): bool => $readings !== []);
    }

    /** @return list<string> subject ids with any reading of the dimension that is current */
    public function entitiesWithCurrent(BackedEnum $dimension): array
    {
        return array_keys(array_filter($this->current, static fn (array $byDimension): bool => isset($byDimension[$dimension->value])));
    }

    /** @return list<string> */
    public function entitiesWithPending(): array
    {
        return array_values(array_filter(array_keys($this->pending), $this->hasPending(...)));
    }

    /** @return list<string> subject ids whose current reading of `$dimension` is `$value` (never `Unknown`) */
    public function entitiesReading(BackedEnum $dimension, StateValue $value): array
    {
        return array_keys(array_filter($this->current, static fn (array $byDimension): bool => ($byDimension[$dimension->value] ?? null)?->value === $value));
    }
}
