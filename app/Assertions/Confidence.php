<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How sure an Assessment is. Never a number: uncalibrated probabilities are refused (PRD §5). */
#[TypeScript]
enum Confidence: string
{
    case Unknown = 'unknown';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
