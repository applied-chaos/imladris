<?php

declare(strict_types=1);

namespace App\Agents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an Agent token may do: `Read` for GET requests, `Write` for those and for writes. Roles still decide where. */
#[TypeScript]
enum AgentScope: string
{
    case Read = 'agent:read';
    case Write = 'agent:write';

    public function allows(bool $write): bool
    {
        return $this === self::Write || ! $write;
    }
}
