<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Who may read an Item's bytes: anyone with `evidence.read`, or only holders of `evidence.read_restricted`. Its description is always visible. */
#[TypeScript]
enum Sensitivity: string
{
    case Standard = 'standard';
    case Restricted = 'restricted';
}
