<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The NVD Mirror's state: CVEs held, feeds loaded, the last run, and how many Reference items NVD created and updated. */
#[TypeScript]
final class NvdStatusData extends Data
{
    /** @param list<NvdFeedData> $feeds */
    public function __construct(
        public int $cve_count,
        #[DataCollectionOf(NvdFeedData::class)]
        public array $feeds,
        public ?NvdRunData $last_run,
        public int $items_created,
        public int $items_updated,
    ) {}
}
