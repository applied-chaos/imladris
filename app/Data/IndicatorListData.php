<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class IndicatorListData extends Data
{
    /** @param list<IndicatorData> $items in code order; counts cover all Indicators, not just those listed */
    public function __construct(
        #[DataCollectionOf(IndicatorData::class)]
        public array $items,
        public IndicatorCountsData $counts,
    ) {}
}
