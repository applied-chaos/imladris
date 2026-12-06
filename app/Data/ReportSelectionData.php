<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\Selection\EventsMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The selection a Report was generated with (ADR 0037). */
#[TypeScript]
final class ReportSelectionData extends Data
{
    /**
     * @param  list<string>  $excluded  every eligible code left out, including Events not Highlighted
     * @param  list<string>  $chosen  the codes the Lead unticked, which prefill the next Report
     * @param  list<ReportCitedExcludedData>  $cited_but_excluded
     */
    public function __construct(
        public EventsMode $events_mode,
        public array $excluded,
        public array $chosen,
        #[DataCollectionOf(ReportCitedExcludedData::class)]
        public array $cited_but_excluded,
    ) {}
}
