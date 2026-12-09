<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why support under an Assertion may no longer hold (ADR 0041, 0045, 0046). */
#[TypeScript]
enum AffectCause: string
{
    case Retracted = 'retracted';
    case SkewCorrected = 'skew_corrected';
}
