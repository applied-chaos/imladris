<?php

declare(strict_types=1);

namespace App\Imports;

/** One record of a bundle that passed the schema, read through typed accessors so handlers never cast `mixed`. */
final readonly class BundleRecord
{
    /** @param array<string, mixed> $data */
    public function __construct(private array $data) {}

    public function id(): string
    {
        return $this->string('id');
    }

    public function type(): string
    {
        return $this->string('type');
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /** A string field, or an empty one when absent. */
    public function string(string $key, string $default = ''): string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function optionalString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function optionalInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /** @return list<string> */
    public function strings(string $key): array
    {
        $value = $this->data[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /** @return array<string, mixed> */
    public function map(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (! is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /** @return list<array<string, mixed>> */
    public function maps(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (! is_array($value)) {
            return [];
        }

        /** @var list<array<string, mixed>> $value */
        return array_values(array_filter($value, is_array(...)));
    }
}
