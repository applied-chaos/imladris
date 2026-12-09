<?php

declare(strict_types=1);

namespace App\Agents;

use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

/** Issues and revokes an Agent's personal access tokens. Plain text exists only in the issue response. */
final readonly class AgentTokens
{
    public const string CLIENT_NAME = 'Agent tokens';

    public function __construct(private ClientRepository $clients) {}

    /** @param list<AgentScope> $scopes */
    public function issue(Principal $agent, string $name, array $scopes): IssuedToken
    {
        $this->ensureClient();

        $result = $agent->createToken($name, array_map(static fn (AgentScope $scope): string => $scope->value, $scopes));
        $token = $result->getToken() ?? throw new \LogicException('Passport issued a token it cannot find.');

        return new IssuedToken($result->accessToken, $token);
    }

    public function revoke(Token $token): void
    {
        DB::transaction(static function () use ($token): void {
            Passport::refreshToken()->newQuery()->where('access_token_id', $token->id)->update(['revoked' => true]);
            $token->revoke();
        });
    }

    /** Passport needs one personal access client per user provider; created on first use so deployments need no setup step. */
    private function ensureClient(): void
    {
        $exists = Passport::client()->newQuery()->where('provider', 'principals')->where('revoked', false)->where('grant_types', 'like', '%personal_access%')->exists();
        if (! $exists) {
            $this->clients->createPersonalAccessGrantClient(self::CLIENT_NAME, 'principals');
        }
    }
}
