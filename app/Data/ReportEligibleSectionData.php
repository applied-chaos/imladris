<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\Selection\ReportSection;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportEligibleSectionData extends Data
{
    /**
     * @param  list<ReportEligibleItemData>  $items
     * @param  list<ReportQuickSelectData>  $quick
     */
    public function __construct(
        public ReportSection $section,
        public string $label,
        #[DataCollectionOf(ReportEligibleItemData::class)]
        public array $items,
        #[DataCollectionOf(ReportQuickSelectData::class)]
        public array $quick = [],
    ) {}
}
