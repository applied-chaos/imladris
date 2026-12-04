<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum FieldState: string
{
    case Identical = 'identical';
    case SurvivorOnly = 'survivor_only';
    case AbsorbedOnly = 'absorbed_only';
    case Conflict = 'conflict';
}
