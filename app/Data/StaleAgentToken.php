<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the revoke used a stale version; `current` is the stored token. */
#[TypeScript]
final class StaleAgentToken extends Data
{
    public function __construct(public string $message, public AgentTokenData $current) {}
}
