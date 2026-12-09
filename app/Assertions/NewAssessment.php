<?php

declare(strict_types=1);

namespace App\Assertions;

/** An Assessment as submitted, before it is tied to a Revision. */
final readonly class NewAssessment
{
    public function __construct(public Confidence $confidence, public string $rationale, public AssessmentMethod $method) {}
}
