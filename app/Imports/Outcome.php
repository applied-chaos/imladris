<?php

declare(strict_types=1);

namespace App\Imports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `created` records are rolled back with their Import; `matched` ones already existed and are left alone. */
#[TypeScript]
enum Outcome: string
{
    case Created = 'created';
    case Matched = 'matched';
}
