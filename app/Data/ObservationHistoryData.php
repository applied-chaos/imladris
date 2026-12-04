<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ObservationHistoryData extends Data
{
    /** @param list<HistoryEntryData> $entries newest first; `next_cursor` is passed as `cursor` for the next page */
    public function __construct(
        public int $total,
        #[DataCollectionOf(HistoryEntryData::class)]
        public array $entries,
        public ?int $next_cursor,
    ) {}
}
