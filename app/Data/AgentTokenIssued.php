<?php

declare(strict_types=1);

namespace App\Data;

use App\Agents\AgentToken;
use App\Agents\AgentTokenStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An `AgentTokenData` plus the only copy of the plain `token` that will ever be shown. */
#[TypeScript]
final class AgentTokenIssued extends Data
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
        public string $token,
    ) {}

    public static function fromIssued(AgentToken $token, string $plain): self
    {
        $data = AgentTokenData::fromToken($token);

        return new self(
            $data->id,
            $data->agent,
            $data->issued_by,
            $data->issued_at,
            $data->expires_at,
            $data->revoked_at,
            $data->last_used_at,
            $data->use_count,
            $data->status,
            $data->version,
            $plain,
        );
    }
}
