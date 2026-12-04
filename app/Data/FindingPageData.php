<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What the Finding page loads: the Finding with its support, and its history. */
#[TypeScript]
final class FindingPageData extends Data
{
    /** @param  list<FindingHistoryEntryData>  $history  newest first */
    public function __construct(
        public FindingDetailData $finding,
        #[DataCollectionOf(FindingHistoryEntryData::class)]
        public array $history,
    ) {}
}
