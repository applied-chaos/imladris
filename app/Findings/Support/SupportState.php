<?php

declare(strict_types=1);

namespace App\Findings\Support;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum SupportState: string
{
    case Supported = 'supported';
    case Unsupported = 'unsupported';
    case Refuted = 'refuted';
}
