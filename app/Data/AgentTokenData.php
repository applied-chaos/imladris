<?php

declare(strict_types=1);

namespace App\Data;

use App\Agents\AgentToken;
use App\Agents\AgentTokenStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AgentTokenData extends Data
{
    public function __construct(
        public string $id,
        public string $agent,
        public string $issued_by,
        public string $issued_at,
        public string $expires_at,
        public ?string $revoked_at,
        public ?string $last_used_at,
        public int $use_count,
        public AgentTokenStatus $status,
        public int $version,
    ) {}

    public static function fromToken(AgentToken $token): self
    {
        return new self(
            $token->id,
            $token->agent->username,
            $token->issuer->username,
            (string) $token->created_at?->toIso8601String(),
            $token->expires_at->toIso8601String(),
            $token->revoked_at?->toIso8601String(),
            $token->last_used_at?->toIso8601String(),
            $token->use_count,
            $token->status(),
            $token->version,
        );
    }
}
