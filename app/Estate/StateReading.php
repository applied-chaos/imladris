<?php

declare(strict_types=1);

namespace App\Estate;

use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Carbon\CarbonImmutable;

/** One State Assertion as the overview reads it: what it says and where it stands in review. */
final readonly class StateReading
{
    public function __construct(
        public string $assertionId,
        public string $reference,
        public string $incidentReference,
        public StateValue $value,
        public Disposition $disposition,
        public ReviewStatus $reviewStatus,
        public string $revisionId,
        public CarbonImmutable $recordedAt,
        public string $recordedBy,
        public ?CarbonImmutable $reviewedAt,
        public ?string $reviewedBy,
    ) {}
}
