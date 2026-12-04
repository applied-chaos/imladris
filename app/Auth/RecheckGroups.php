<?php

declare(strict_types=1);

namespace App\Auth;

use App\Agents\AgentTokens;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

/**
 * Re-reads a person's claims (groups, Admin) with the refresh token held on the Principal, at most
 * once per window however many sessions or CLI tokens they have. A refusal revokes their tokens.
 */
final class RecheckGroups
{
    public function __construct(private readonly OidcClient $client, private readonly SyncPrincipal $sync, private readonly AgentTokens $agentTokens) {}

    public function __invoke(Principal $principal): RecheckResult
    {
        if ($principal->kind !== PrincipalKind::Human || ! $this->isDue($principal)) {
            return RecheckResult::Current;
        }

        try {
            // Rotating refresh tokens must not be spent twice, so concurrent requests wait for one refresh.
            $result = Cache::lock('oidc-recheck:'.$principal->id, 15)->block(
                10,
                fn (): RecheckResult => $this->refresh($principal),
            );

            return $result instanceof RecheckResult ? $result : RecheckResult::Unavailable;
        } catch (LockTimeoutException) {
            return RecheckResult::Unavailable;
        }
    }

    public function remember(Principal $principal, ?string $refreshToken): void
    {
        $principal->forceFill([
            'oidc_refresh_token' => $refreshToken,
            'groups_checked_at' => Date::now(),
        ])->save();
    }

    private function isDue(Principal $principal): bool
    {
        $checkedAt = $principal->groups_checked_at;

        return $checkedAt === null
            || $checkedAt->addMinutes(config()->integer('oidc.session.recheck_minutes'))->isPast();
    }

    private function refresh(Principal $principal): RecheckResult
    {
        $principal->refresh();
        if (! $this->isDue($principal)) {
            return RecheckResult::Current;
        }

        $stored = $principal->oidc_refresh_token;
        if ($stored === null) {
            return $this->refuse($principal);
        }

        try {
            $identity = $this->client->provider()->identityFromRefreshToken($stored);
        } catch (RequestException $e) {
            return $e->response->clientError() ? $this->refuse($principal) : RecheckResult::Unavailable;
        } catch (InvalidIdentity) {
            return $this->refuse($principal);
        }

        if ($identity->claims->issuer !== $principal->issuer || $identity->claims->subject !== $principal->subject) {
            return $this->refuse($principal);
        }

        try {
            ($this->sync)($identity->claims);
        } catch (InvalidIdentity) {
            return $this->refuse($principal);
        }

        $principal->refresh();
        $this->remember($principal, $identity->refreshToken);

        return RecheckResult::Current;
    }

    private function refuse(Principal $principal): RecheckResult
    {
        DB::transaction(function () use ($principal): void {
            $this->agentTokens->revokeAllIssuedBy($principal);
            $tokenIds = Passport::token()->newQuery()->where('user_id', $principal->id)->pluck('id');
            Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
            Passport::token()->newQuery()->whereIn('id', $tokenIds)->update(['revoked' => true]);
            $principal->forceFill(['oidc_refresh_token' => null])->save();
        });

        return RecheckResult::Refused;
    }
}
