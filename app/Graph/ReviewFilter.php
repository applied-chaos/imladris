<?php

declare(strict_types=1);

namespace App\Graph;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReviewFilter: string
{
    case Accepted = 'accepted';
    case IncludeProposed = 'include_proposed';
}
