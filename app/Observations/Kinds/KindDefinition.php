<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use Illuminate\Validation\ValidationException;

/**
 * The fields of one Observation kind, how they are validated and canonicalised, and what makes two of them the same
 * thing (the natural key, ADR 0001). Fields in `references()` hold the code of another Observation in the request and
 * a foreign key in the database; every other field is stored in `details`.
 */
abstract class KindDefinition
{
    /** @return array<string, array<int, mixed>> */
    abstract public function rules(): array;

    /**
     * Canonical stored form of the validated, non-reference fields, with defaults filled in.
     *
     * @param  array<string, mixed>  $valid
     * @return array<string, mixed>
     */
    abstract public function normalise(array $valid): array;

    /**
     * What makes this Observation the same as another of its kind within an Incident.
     *
     * @param  array<string, mixed>  $details
     */
    abstract public function key(array $details, ?string $hostId, ?string $targetId): string;

    /** @param array<string, mixed> $details */
    abstract public function display(array $details, ?string $hostCode, ?string $targetCode): string;

    /**
     * Field name to the Observations it may point at. `host` and `target` are columns; every other field is rows of
     * `observation_references`.
     *
     * @return array<string, ReferenceField>
     */
    public function references(): array
    {
        return [];
    }

    /**
     * `key()` for a kind whose identity includes typed references; the default ignores them.
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, string|list<string>|null>  $references  row-backed field to Observation id (ids in order for a list)
     */
    public function keyWith(array $details, ?string $hostId, ?string $targetId, array $references): string
    {
        return $this->key($details, $hostId, $targetId);
    }

    /**
     * `display()` counterpart of `keyWith()`.
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, string|list<string>|null>  $references  row-backed field to Observation code
     */
    public function displayWith(array $details, ?string $hostCode, ?string $targetCode, array $references): string
    {
        return $this->display($details, $hostCode, $targetCode);
    }

    /**
     * The references stored as rows, not as the `host_id` and `target_id` columns.
     *
     * @return array<string, ReferenceField>
     */
    final public function rowReferences(): array
    {
        return array_diff_key($this->references(), ['host' => 0, 'target' => 0]);
    }

    /**
     * Cross-field rules.
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, string|list<string>|null>  $refs  reference field to Observation code (codes for a list)
     *
     * @throws ValidationException
     */
    public function check(array $details, array $refs): void {}

    /** @return list<string> */
    final public function fields(): array
    {
        return array_values(array_unique(array_map(static fn (string $rule): string => explode('.', $rule)[0], array_keys($this->rules()))));
    }

    /** @return list<string> */
    final public function detailFields(): array
    {
        return array_values(array_diff($this->fields(), array_keys($this->references())));
    }

    /**
     * Trims strings and reads empty ones as absent.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function prepare(array $attributes): array
    {
        return array_map(static function (mixed $value): mixed {
            $value = is_string($value) ? trim($value) : $value;

            return $value === '' ? null : $value;
        }, $attributes);
    }

    protected static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    protected static function optionalText(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    protected static function optionalInt(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }
}
