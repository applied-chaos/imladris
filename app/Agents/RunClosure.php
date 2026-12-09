<?php

declare(strict_types=1);

namespace App\Agents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RunClosure: string
{
    case Explicit = 'explicit';
    case Idle = 'idle';
}
