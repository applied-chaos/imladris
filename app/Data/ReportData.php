<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Incident report as of one instant (PRD FR-15): the accepted Assertions and the reasons to hold any Assertion loosely. A
 * projection of Assertions, Reviews and Assessments, never a source of truth; the same `as_of` over the same records gives the same bytes.
 */
#[TypeScript]
final class ReportData extends Data
{
    /**
     * @param  list<ReportConclusionData>  $conclusions  by Assertion reference number
     * @param  list<ReportVulnerabilityData>  $vulnerabilities  by Instance reference number
     * @param  list<ReportLimitationData>  $limitations  by Assertion reference number, then kind
     */
    public function __construct(
        public ReportIncidentData $incident,
        public string $as_of,
        public ReportCountsData $counts,
        #[DataCollectionOf(ReportConclusionData::class)]
        public array $conclusions,
        #[DataCollectionOf(ReportVulnerabilityData::class)]
        public array $vulnerabilities,
        #[DataCollectionOf(ReportLimitationData::class)]
        public array $limitations,
    ) {}
}
