<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Observation;
use Carbon\CarbonImmutable;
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

    /** @return array<string, string> */
    public function messages(): array
    {
        return [];
    }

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
     * @return array<string, ReferenceField>
     */
    public function references(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string|list<string>|null>  $references  row-backed field to Observation id (ids in order for a list)
     */
    public function keyWith(array $details, ?string $hostId, ?string $targetId, array $references): string
    {
        return $this->key($details, $hostId, $targetId);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string|list<string>|null>  $references  row-backed field to Observation code
     */
    public function displayWith(array $details, ?string $hostCode, ?string $targetCode, array $references): string
    {
        return $this->display($details, $hostCode, $targetCode);
    }

    /**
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

    /**
     * Rules that need the referenced Observations themselves (their Host, their own references).
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, Observation|list<Observation>|null>  $related  reference field to what it resolved to
     * @param  string|null  $selfId  the Observation being edited, null on create
     *
     * @throws ValidationException
     */
    public function checkRelated(array $details, array $related, ?string $selfId): void {}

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

    /** A timestamp as UTC to the millisecond (ADR 0029); rules require an offset, so the zone is never guessed. */
    protected static function instant(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc()->format('Y-m-d\TH:i:s.v\Z') : null;
    }

    protected static function optionalBool(mixed $value): ?bool
    {
        return is_bool($value) ? $value : (in_array($value, [1, '1'], true) ? true : (in_array($value, [0, '0'], true) ? false : null));
    }

    protected static function lowerHex(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? strtolower($value) : null;
    }

    /**
     * @return list<string>
     */
    protected static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_unique(array_filter($value, static fn (mixed $v): bool => is_string($v) && $v !== ''))) : [];
    }

    protected const string OFFSET = '/(Z|[+-]\d{2}:?\d{2})$/';
}
