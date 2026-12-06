<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\Selection\EventsMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportSelectionData extends Data
{
    /**
     * @param  list<string>  $excluded
     * @param  list<string>  $chosen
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
