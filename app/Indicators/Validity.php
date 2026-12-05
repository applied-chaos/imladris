<?php

declare(strict_types=1);

namespace App\Indicators;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The `valid` filter of the Indicator list: expired means `valid_until` has passed. */
#[TypeScript]
enum Validity: string
{
    case Current = 'current';
    case Expired = 'expired';
}
