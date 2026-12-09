<?php

declare(strict_types=1);

namespace App\Entities;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A name or address that identifies an Entity during `[validFrom, validTo)`; either bound null means unbounded (ADR 0047).
 * Built from a validated request or a stored payload, so it only checks what the type system cannot.
 */
final readonly class EntityIdentifier
{
    public function __construct(
        public IdentifierNamespace $namespace,
        public string $value,
        public ?CarbonImmutable $validFrom,
        public ?CarbonImmutable $validTo,
        public string $source,
    ) {
        if ($validFrom !== null && $validTo !== null && ! $validFrom->lessThan($validTo)) {
            throw new InvalidArgumentException('An identifier window must end after it begins.');
        }
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $namespace = $data['namespace'];
        $value = $data['value'];
        $from = $data['valid_from'] ?? null;
        $to = $data['valid_to'] ?? null;
        $source = $data['source'];
        assert(is_string($namespace) && is_string($value) && is_string($source));
        assert(($from === null || is_string($from)) && ($to === null || is_string($to)));

        return new self(
            IdentifierNamespace::from($namespace),
            $value,
            $from === null ? null : new CarbonImmutable($from),
            $to === null ? null : new CarbonImmutable($to),
            $source,
        );
    }

    /** @return array{namespace: string, value: string, valid_from: string|null, valid_to: string|null, source: string} */
    public function toArray(): array
    {
        return [
            'namespace' => $this->namespace->value,
            'value' => $this->value,
            'valid_from' => $this->validFrom?->utc()->toIso8601String(),
            'valid_to' => $this->validTo?->utc()->toIso8601String(),
            'source' => $this->source,
        ];
    }

    /** Whether the two windows share any instant. */
    public function overlaps(self $other): bool
    {
        return ($this->validFrom === null || $other->validTo === null || $this->validFrom->lessThan($other->validTo))
            && ($other->validFrom === null || $this->validTo === null || $other->validFrom->lessThan($this->validTo));
    }

    /** The same name over the same window (the source may differ). */
    public function sameAs(self $other): bool
    {
        return $this->namespace === $other->namespace && $this->value === $other->value
            && $this->sameBound($this->validFrom, $other->validFrom)
            && $this->sameBound($this->validTo, $other->validTo);
    }

    private function sameBound(?CarbonImmutable $a, ?CarbonImmutable $b): bool
    {
        return $a === null ? $b === null : ($b !== null && $a->equalTo($b));
    }
}
