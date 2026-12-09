<?php

declare(strict_types=1);

namespace App\Data;

use App\Agents\AgentScope;
use Laravel\Passport\Token;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Agent's token as listed: never the secret, which is shown once when the token is issued. */
#[TypeScript]
final class AgentTokenData extends Data
{
    /** @param list<AgentScope> $scopes */
    public function __construct(
        public string $id,
        public string $name,
        public array $scopes,
        public bool $revoked,
        public ?string $expires_at,
        public string $created_at,
    ) {}

    public static function fromToken(Token $token): self
    {
        $scopes = array_values(array_filter(array_map(static fn (mixed $scope): ?AgentScope => is_string($scope) ? AgentScope::tryFrom($scope) : null, $token->scopes ?? [])));

        return new self(
            $token->id,
            $token->name ?? '',
            $scopes,
            (bool) $token->revoked,
            $token->expires_at?->toIso8601String(),
            $token->created_at?->toIso8601String() ?? '',
        );
    }
}
