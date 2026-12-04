<?php

declare(strict_types=1);

namespace App\Retention;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PurgeState: string
{
    case NotYet = 'not_yet';
    case Eligible = 'eligible';
    case Purged = 'purged';
}
