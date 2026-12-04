<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SearchResultsData extends Data
{
    /** @param list<SearchHitData> $hits grouped by kind, at most eight per kind */
    public function __construct(
        #[DataCollectionOf(SearchHitData::class)]
        public array $hits,
    ) {}
}
