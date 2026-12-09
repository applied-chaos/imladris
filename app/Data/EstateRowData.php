<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Entity of the Estate overview with all four dimensions, in the order compromise, containment, remediation, coverage, and its Vulnerability Instance counts. */
#[TypeScript]
final class EstateRowData extends Data
{
    /** @param list<EstateStateData> $states */
    public function __construct(
        public EntityData $entity,
        #[DataCollectionOf(EstateStateData::class)]
        public array $states,
        public EstateVulnerabilityData $vulnerabilities,
    ) {}
}
