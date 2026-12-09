<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Entity's Revisions, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class EntityRevisionPage extends Data
{
    /** @param list<EntityRevisionData> $data */
    public function __construct(
        #[DataCollectionOf(EntityRevisionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
