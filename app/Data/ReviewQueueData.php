<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The proposed claims of an Incident, newest first. */
#[TypeScript]
final class ReviewQueueData extends Data
{
    /**
     * @param  list<ReviewClaimData>  $items
     * @param  list<ReviewAgentCountData>  $agents  by name
     * @param  list<ReviewImportCountData>  $imports  by Import code
     */
    public function __construct(
        #[DataCollectionOf(ReviewClaimData::class)]
        public array $items,
        public ReviewCountsData $counts,
        #[DataCollectionOf(ReviewAgentCountData::class)]
        public array $agents,
        #[DataCollectionOf(ReviewImportCountData::class)]
        public array $imports = [],
    ) {}
}
