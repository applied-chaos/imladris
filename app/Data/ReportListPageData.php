<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `status` is the applied filter (`all` or a `ReportStatus` value); `counts` ignore it so the chips stay stable. */
#[TypeScript]
final class ReportListPageData extends Data
{
    /**
     * @param  list<ReportSummaryData>  $reports  newest first
     * @param  array<string, int>  $counts
     * @param  list<Tlp>  $ceilings  loosest first
     */
    public function __construct(
        #[DataCollectionOf(ReportSummaryData::class)]
        public array $reports,
        public string $status,
        public array $counts,
        public bool $can_generate,
        public Tlp $default_ceiling,
        public array $ceilings,
    ) {}
}
