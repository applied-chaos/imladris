<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One page of search results, best match first. There is deliberately no total: a count would include records the caller cannot
 * see.
 */
#[TypeScript]
final class SearchPage extends Data
{
    /** @param list<SearchHitData> $data */
    public function __construct(
        #[DataCollectionOf(SearchHitData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
