<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** People sign in through a provider; Agents are created by an Administrator and use tokens only (ADR 0043). */
#[TypeScript]
enum PrincipalKind: string
{
    case Person = 'person';
    case Agent = 'agent';
}
