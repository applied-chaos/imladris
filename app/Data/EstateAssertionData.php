<?php

declare(strict_types=1);

namespace App\Data;

use App\Estate\StateReading;
use App\Estate\StateValue;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A State Assertion as the Estate overview shows it. `revision_id` is the Revision read; `reviewed_at` and `reviewed_by` are the
 * latest Review (null while unreviewed). Open the Assertion in its Incident for statement, support and history.
 */
#[TypeScript]
final class EstateAssertionData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident,
        public StateValue $value,
        public Disposition $disposition,
        public ReviewStatus $review_status,
        public string $revision_id,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $reviewed_at,
        public ?string $reviewed_by,
    ) {}

    public static function fromReading(StateReading $reading): self
    {
        return new self(
            $reading->assertionId,
            $reading->reference,
            $reading->incidentReference,
            $reading->value,
            $reading->disposition,
            $reading->reviewStatus,
            $reading->revisionId,
            $reading->recordedAt->toIso8601String(),
            $reading->recordedBy,
            $reading->reviewedAt?->toIso8601String(),
            $reading->reviewedBy,
        );
    }
}
