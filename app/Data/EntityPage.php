<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Entities ordered by reference; `next_cursor` is null on the last page. */
#[TypeScript]
final class EntityPage extends Data
{
    /** @param list<EntityData> $data */
    public function __construct(
        #[DataCollectionOf(EntityData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
