<?php

declare(strict_types=1);

namespace App\Agents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum AgentTokenStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
