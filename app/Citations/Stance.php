<?php

declare(strict_types=1);

namespace App\Citations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Whether a Citation supports or refutes the claim it is attached to. */
#[TypeScript]
enum Stance: string
{
    case Supports = 'supports';
    case Refutes = 'refutes';
}
