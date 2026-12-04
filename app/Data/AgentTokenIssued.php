<?php

declare(strict_types=1);

namespace App\Data;

use App\Agents\AgentToken;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The token record plus the only copy of the plain `token` that will ever be shown. */
#[TypeScript]
final class AgentTokenIssued extends AgentTokenData
{
    public function __construct(
        string $id,
        string $agent,
        string $issued_by,
        string $issued_at,
        string $expires_at,
        ?string $revoked_at,
        ?string $last_used_at,
        int $use_count,
        \App\Agents\AgentTokenStatus $status,
        int $version,
        public string $token,
    ) {
        parent::__construct($id, $agent, $issued_by, $issued_at, $expires_at, $revoked_at, $last_used_at, $use_count, $status, $version);
    }

    public static function fromIssued(AgentToken $token, string $plain): self
    {
        $data = parent::fromToken($token);

        return new self(
            $data->id, $data->agent, $data->issued_by, $data->issued_at, $data->expires_at, $data->revoked_at,
            $data->last_used_at, $data->use_count, $data->status, $data->version, $plain,
        );
    }
}
