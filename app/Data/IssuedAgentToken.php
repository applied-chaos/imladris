<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A newly issued token. `token` is the bearer secret and is never shown again. */
#[TypeScript]
final class IssuedAgentToken extends Data
{
    public function __construct(
        public string $token,
        public AgentTokenData $details,
    ) {}
}
