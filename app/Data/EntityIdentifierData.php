<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\EntityIdentifier;
use App\Entities\IdentifierNamespace;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A name or address of an Entity over `[valid_from, valid_to)` (ISO 8601, UTC); a null bound is unbounded. */
#[TypeScript]
final class EntityIdentifierData extends Data
{
    public function __construct(
        public IdentifierNamespace $namespace,
        public string $value,
        public ?string $valid_from,
        public ?string $valid_to,
        public string $source,
    ) {}

    public static function fromIdentifier(EntityIdentifier $identifier): self
    {
        return new self($identifier->namespace, $identifier->value, $identifier->validFrom?->utc()->toIso8601String(), $identifier->validTo?->utc()->toIso8601String(), $identifier->source);
    }
}
