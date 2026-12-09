<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\IdentifierClash;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body (`entity.identifier_clash`): an identifier is active on another Entity in an overlapping window; `matches` names each. */
#[TypeScript]
final class EntityClashData extends Data
{
    /** @param list<EntityMatchData> $matches */
    public function __construct(
        public string $message,
        #[DataCollectionOf(EntityMatchData::class)]
        public array $matches,
        public string $code = 'entity.identifier_clash',
    ) {}

    public static function fromClash(IdentifierClash $clash): self
    {
        return new self($clash->getMessage(), array_map(EntityMatchData::fromMatch(...), $clash->matches));
    }
}
