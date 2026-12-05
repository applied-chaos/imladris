<?php

declare(strict_types=1);

namespace App\Auth;

use App\Accounts\Avatars;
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
 * Re-reads a person's identities (groups, Admin) with the refresh tokens held on them, then the allowlist,
 * at most once per window however many sessions or CLI tokens they have. A refusal revokes their tokens.
 */
final readonly class RecheckGroups
{
    public function __construct(private SignInProviders $providers, private SignIn $signIn, private AgentTokens $agentTokens, private Avatars $avatars) {}

    public function __invoke(Principal $principal): RecheckResult
    {
        if ($principal->kind !== PrincipalKind::Human || ! $this->isDue($principal)) {
            return RecheckResult::Current;
        }

        try {
            // Rotating refresh tokens must not be spent twice, so concurrent requests wait for one refresh.
            $result = Cache::lock('oidc-recheck:'.$principal->id, 15)->block(
                10,
                fn (): RecheckResult => $this->recheck($principal),
            );

            return $result instanceof RecheckResult ? $result : RecheckResult::Unavailable;
        } catch (LockTimeoutException) {
            return RecheckResult::Unavailable;
        }
    }

    public function checked(Principal $principal): void
    {
        $principal->forceFill(['groups_checked_at' => Date::now()])->save();
    }

    private function isDue(Principal $principal): bool
    {
        $checkedAt = $principal->groups_checked_at;

        return $checkedAt === null
            || $checkedAt->addMinutes(config()->integer('oidc.session.recheck_minutes'))->isPast();
    }

    private function recheck(Principal $principal): RecheckResult
    {
        $principal->refresh();
        if (! $this->isDue($principal)) {
            return RecheckResult::Current;
        }

        $enabled = $this->providers->available();
        $identities = [];
        $pictures = [];
        foreach ($principal->identities()->get() as $identity) {
            // A provider switched off no longer vouches for anyone.
            if (! in_array($identity->provider, $enabled, true)) {
                continue;
            }
            $provider = $this->providers->get($identity->provider);
            if ($provider->refreshes()) {
                $result = $this->refreshed($identity, $provider, $pictures);
                if ($result !== RecheckResult::Current) {
                    return $result === RecheckResult::Refused ? $this->refuse($principal) : $result;
                }
            }
            $identities[] = $identity;
        }

        try {
            $this->signIn->readmit($principal, $identities);
        } catch (NotAllowed) {
            return $this->refuse($principal);
        }
        $this->checked($principal);
        foreach ($identities as $identity) {
            // The same URL as last time is not fetched again: the recheck runs inside a request.
            $this->avatars->refreshFromProvider($principal, $identity, $pictures[$identity->id] ?? null, skipUnchanged: true);
        }

        return RecheckResult::Current;
    }

    /** @param array<string, string|null> $pictures the fresh picture URL per identity id, filled in here */
    private function refreshed(Identity $identity, SignInProvider $provider, array &$pictures): RecheckResult
    {
        $stored = $identity->refresh_token;
        if ($stored === null) {
            return RecheckResult::Refused;
        }

        try {
            $fresh = $provider->refresh($stored);
        } catch (RequestException $e) {
            return $e->response->clientError() ? RecheckResult::Refused : RecheckResult::Unavailable;
        } catch (InvalidIdentity) {
            return RecheckResult::Refused;
        }

        if ($fresh === null || $fresh->subject !== $identity->subject) {
            return RecheckResult::Refused;
        }
        $identity->absorb($fresh);
        $pictures[$identity->id] = $fresh->avatarUrl;

        return RecheckResult::Current;
    }

    private function refuse(Principal $principal): RecheckResult
    {
        DB::transaction(function () use ($principal): void {
            $this->agentTokens->revokeAllIssuedBy($principal);
            $tokenIds = Passport::token()->newQuery()->where('user_id', $principal->id)->pluck('id');
            Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
            Passport::token()->newQuery()->whereIn('id', $tokenIds)->update(['revoked' => true]);
            Identity::query()->where('principal_id', $principal->id)->update(['refresh_token' => null]);
        });

        return RecheckResult::Refused;
    }
}
