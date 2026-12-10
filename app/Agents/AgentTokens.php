<?php

declare(strict_types=1);

namespace App\Agents;

use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Support\Scalar;
use App\Timeline\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Creates Agents and issues and revokes their personal access tokens, audited. Plain text exists only in the issue response. */
final readonly class AgentTokens
{
    public const string CLIENT_NAME = 'Agent tokens';

    public function __construct(private ClientRepository $clients) {}

    public function create(string $username, string $displayName, Principal $by, ?Track $defaultTrack = null): Principal
    {
        return DB::transaction(static function () use ($username, $displayName, $by, $defaultTrack): Principal {
            $agent = Principal::query()->create(['kind' => PrincipalKind::Agent, 'username' => $username, 'display_name' => $displayName, 'is_admin' => false, 'default_track' => $defaultTrack]);
            AuditTrail::append(AuditEntity::Principals, $agent->id, AuditAction::Created, $by->id, null, ['kind' => PrincipalKind::Agent->value, 'username' => $username, 'display_name' => $displayName, 'default_track' => $defaultTrack?->value]);

            return $agent;
        });
    }

    /** Observations the Agent submits later take the new default; earlier ones keep the track they were stored with. */
    public function setDefaultTrack(Principal $agent, ?Track $track, Principal $by): Principal
    {
        return DB::transaction(static function () use ($agent, $track, $by): Principal {
            $locked = Principal::query()->whereKey($agent->id)->lockForUpdate()->firstOrFail();
            if ($locked->default_track === $track) {
                return $locked;
            }
            $before = ['default_track' => $locked->default_track?->value];
            $locked->forceFill(['default_track' => $track])->save();
            AuditTrail::append(AuditEntity::Principals, $locked->id, AuditAction::Updated, $by->id, $before, ['default_track' => $track?->value]);

            return $locked;
        });
    }

    /** @param list<AgentScope> $scopes */
    public function issue(Principal $agent, string $name, array $scopes, Principal $by): IssuedToken
    {
        $this->ensureClient();

        return DB::transaction(static function () use ($agent, $name, $scopes, $by): IssuedToken {
            $values = array_map(static fn (AgentScope $scope): string => $scope->value, $scopes);
            $result = $agent->createToken($name, $values);
            $token = $result->getToken() ?? throw new \LogicException('Passport issued a token it cannot find.');
            AuditTrail::append(AuditEntity::Principals, $agent->id, AuditAction::TokenIssued, $by->id, null, ['token_id' => $token->id, 'name' => $name, 'scopes' => $values]);

            return new IssuedToken($result->accessToken, $token);
        });
    }

    /** Revoking a revoked token changes nothing and writes no audit row. */
    public function revoke(Token $token, Principal $by): void
    {
        DB::transaction(static function () use ($token, $by): void {
            $locked = Passport::token()->newQuery()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            if ($locked->revoked) {
                return;
            }
            Passport::refreshToken()->newQuery()->where('access_token_id', $token->id)->update(['revoked' => true]);
            $locked->revoke();
            AuditTrail::append(AuditEntity::Principals, Scalar::string($locked->user_id), AuditAction::TokenRevoked, $by->id, null, ['token_id' => $locked->id]);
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

    /** @return Builder<Token> */
    public static function listing(Principal $agent): Builder
    {
        return Passport::token()->newQuery()->where('user_id', $agent->id)->orderBy('created_at')->orderBy('id');
    }

    /** The Agent's token by id; 404 otherwise. */
    public static function find(Principal $agent, string $id): Token
    {
        return Passport::token()->newQuery()->where('user_id', $agent->id)->whereKey($id)->first() ?? throw new NotFoundHttpException;
    }
}
