<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Published Reports, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class PublishedReportPage extends Data
{
    /** @param list<PublishedReportSummaryData> $data */
    public function __construct(
        #[DataCollectionOf(PublishedReportSummaryData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
