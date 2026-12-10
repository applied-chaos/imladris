<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A recorded Assessment together with the Assertion it now belongs to. */
#[TypeScript]
final class AssessmentResult extends Data
{
    public function __construct(public AssessmentData $assessment, public AssertionData $assertion) {}
}
