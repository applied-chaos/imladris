<?php

declare(strict_types=1);

namespace App\Estate;

/**
 * What every State Assertion visible to one caller says, by canonical Entity and dimension: the `current` reading (the latest
 * accepted and reviewed one, none means `unknown`) and the `pending` proposals shown apart (ADR 0045).
 */
final readonly class EstateReadings
{
    /**
     * @param  array<string, array<string, StateReading>>  $current  by Entity id, then dimension
     * @param  array<string, array<string, list<StateReading>>>  $pending  by Entity id, then dimension, newest first
     */
    public function __construct(private array $current, private array $pending) {}

    public function current(string $entityId, StateDimension $dimension): ?StateReading
    {
        return $this->current[$entityId][$dimension->value] ?? null;
    }

    /** @return list<StateReading> */
    public function pending(string $entityId, StateDimension $dimension): array
    {
        return $this->pending[$entityId][$dimension->value] ?? [];
    }

    public function value(string $entityId, StateDimension $dimension): StateValue
    {
        return $this->current($entityId, $dimension)->value ?? StateValue::Unknown;
    }

    public function hasPending(string $entityId): bool
    {
        return array_any(StateDimension::cases(), fn (StateDimension $dimension): bool => $this->pending($entityId, $dimension) !== []);
    }

    /** @return list<string> Entity ids with any reading of the dimension that is current */
    public function entitiesWithCurrent(StateDimension $dimension): array
    {
        return array_keys(array_filter($this->current, static fn (array $byDimension): bool => isset($byDimension[$dimension->value])));
    }

    /** @return list<string> */
    public function entitiesWithPending(): array
    {
        return array_values(array_filter(array_keys($this->pending), $this->hasPending(...)));
    }

    /** @return list<string> Entity ids whose current reading of `$dimension` is `$value` (never `Unknown`) */
    public function entitiesReading(StateDimension $dimension, StateValue $value): array
    {
        return array_keys(array_filter($this->current, static fn (array $byDimension): bool => ($byDimension[$dimension->value] ?? null)?->value === $value));
    }
}
