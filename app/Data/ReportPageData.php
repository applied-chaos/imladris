<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Reports page of an Incident: the report as of the time asked (`as_of` echoes the query, null for now) and the Published Reports so far. */
#[TypeScript]
final class ReportPageData extends Data
{
    /** @param list<PublishedReportSummaryData> $published newest first, the first 200 */
    public function __construct(
        public IncidentData $incident,
        public ReportView $view,
        public ?string $as_of,
        #[DataCollectionOf(PublishedReportSummaryData::class)]
        public array $published,
    ) {}
}
