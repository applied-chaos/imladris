<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\AssessmentMethod;
use App\Assertions\Confidence;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A judgement of one Revision's confidence. Later Assessments of the same Revision supersede earlier ones, which stay. */
#[TypeScript]
final class AssessmentData extends Data
{
    public function __construct(
        public string $id,
        public string $revision_id,
        public int $revision_number,
        public Confidence $confidence,
        public string $rationale,
        public AssessmentMethod $method,
        public string $assessed_by,
        public ?string $agent_run_id,
        public string $recorded_at,
    ) {}
}
