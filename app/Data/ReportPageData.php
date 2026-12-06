<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportPageData extends Data
{
    /**
     * @param  list<ReportExportData>  $exports  newest first
     * @param  list<Tlp>  $ceilings  loosest first
     */
    public function __construct(
        public ReportData $report,
        public ReportHtmlData $html,
        #[DataCollectionOf(ReportExportData::class)]
        public array $exports,
        public bool $can_generate,
        public bool $can_approve,
        public bool $can_export,
        public Tlp $default_ceiling,
        public array $ceilings,
    ) {}
}
