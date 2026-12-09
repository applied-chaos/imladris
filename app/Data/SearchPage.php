<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One page of search results, best match first. There is deliberately no total: a count would include records the caller cannot
 * see. `truncated` is true when some kind has more candidates than a search reads (500 of each), so narrow the search.
 */
#[TypeScript]
final class SearchPage extends Data
{
    /** @param list<SearchHitData> $data */
    public function __construct(
        #[DataCollectionOf(SearchHitData::class)]
        public array $data,
        public bool $truncated,
        public ?string $next_cursor,
    ) {}
}
