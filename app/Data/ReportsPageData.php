<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportsPageData extends Data
{
    /**
     * @param  list<ReportSummaryData>  $reports  newest first
     * @param  list<ReportExportData>  $exports  of the shown Report, newest first
     * @param  list<Tlp>  $ceilings  loosest first
     */
    public function __construct(
        #[DataCollectionOf(ReportSummaryData::class)]
        public array $reports,
        public ?ReportData $report,
        #[DataCollectionOf(ReportExportData::class)]
        public array $exports,
        public bool $can_generate,
        public bool $can_approve,
        public bool $can_export,
        public Tlp $default_ceiling,
        public array $ceilings,
        public ?ReportHtmlData $html = null,
    ) {}
}
