<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\Selection\EventsMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What generating a Report would offer: every eligible item (accepted, Supported, within the ceiling) by section. */
#[TypeScript]
final class ReportSelectionPreviewData extends Data
{
    /**
     * @param  list<ReportEligibleSectionData>  $sections
     * @param  list<ReportCitedExcludedData>  $cited_but_excluded
     */
    public function __construct(
        #[DataCollectionOf(ReportEligibleSectionData::class)]
        public array $sections,
        public EventsMode $events_mode,
        public int $events_total,
        public int $events_highlighted,
        public int $events_selected,
        #[DataCollectionOf(ReportCitedExcludedData::class)]
        public array $cited_but_excluded,
    ) {}
}
