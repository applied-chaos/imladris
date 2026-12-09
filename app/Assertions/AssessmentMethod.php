<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How an Assessment was reached. */
#[TypeScript]
enum AssessmentMethod: string
{
    case Analyst = 'analyst';
    case Model = 'model';
    case Heuristic = 'heuristic';
}
