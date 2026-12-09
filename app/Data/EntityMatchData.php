<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\IdentifierMatch;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An identifier of the request (`requested`), the overlapping one already held (`existing`) and the Entity holding it. */
#[TypeScript]
final class EntityMatchData extends Data
{
    public function __construct(public EntityIdentifierData $requested, public EntityIdentifierData $existing, public EntityData $entity) {}

    public static function fromMatch(IdentifierMatch $match): self
    {
        return new self(EntityIdentifierData::fromIdentifier($match->requested), EntityIdentifierData::fromIdentifier($match->existing), EntityData::fromEntity($match->entity));
    }
}
