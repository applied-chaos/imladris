<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Which value a Merge keeps for a field the two Observations disagree on. */
#[TypeScript]
enum Resolution: string
{
    case Survivor = 'survivor';
    case Absorbed = 'absorbed';
    case Both = 'both';
}
