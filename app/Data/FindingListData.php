<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FindingListData extends Data
{
    /** @param list<FindingData> $items newest activity first; `counts` cover all Findings, not just those listed */
    public function __construct(
        #[DataCollectionOf(FindingData::class)]
        public array $items,
        public FindingCountsData $counts,
        public string $filter = '',
        public ?string $filter_error = null,
    ) {}
}
