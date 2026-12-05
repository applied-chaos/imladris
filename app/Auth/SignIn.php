<?php

declare(strict_types=1);

namespace App\Auth;

use App\Accounts\Avatars;
use App\Auth\Allowlist\Allowlist;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The allowlist is decided before anything is written, so a refusal leaves no trace (ADR 0025).
 */
final readonly class SignIn
{
    public function __construct(private Allowlist $allowlist, private SignInProviders $providers, private Avatars $avatars) {}

    /**
     * @throws NotAllowed
     * @throws InvalidIdentity
     */
    public function __invoke(ProviderIdentity $incoming): Principal
    {
        try {
            $principal = DB::transaction(fn (): Principal => $this->signIn($incoming));
        } catch (UniqueConstraintViolationException $e) {
            throw new InvalidIdentity('That username or identity belongs to someone else.', previous: $e);
        }

        // After commit: a slow picture host must not hold the sign-in transaction open.
        $identity = Identity::query()->where('provider', $incoming->provider)->where('subject', $incoming->subject)->first();
        if ($identity !== null) {
            $this->avatars->refreshFromProvider($principal, $identity, $incoming->avatarUrl);
        }

        return $principal;
    }

    /**
     * @param  list<Identity>  $identities
     *
     * @throws NotAllowed
     */
    public function readmit(Principal $principal, array $identities): void
    {
        $admin = $this->admin(array_map(static fn (Identity $i): ProviderIdentity => $i->facts(), $identities));

        DB::transaction(static function () use ($principal, $identities, $admin): void {
            foreach ($identities as $identity) {
                $identity->save();
            }
            $principal->forceFill(['is_admin' => $admin])->save();
        });
    }

    private function signIn(ProviderIdentity $incoming): Principal
    {
        $existing = Identity::query()
            ->where('provider', $incoming->provider)
            ->where('subject', $incoming->subject)
            ->lockForUpdate()
            ->first();
        $principal = $existing->principal ?? $this->linkTarget($incoming);

        $identities = [$incoming];
        if ($principal !== null) {
            foreach ($principal->identities()->get() as $other) {
                if ($other->id !== $existing?->id) {
                    $identities[] = $other->facts();
                }
            }
        }
        $admin = $this->admin($identities);

        $principal ??= new Principal([
            'kind' => PrincipalKind::Human,
            'username' => $this->newUsername($incoming),
            'display_name' => $incoming->displayName,
        ]);
        if ($incoming->provider === $this->providers->primary()) {
            $principal->fill(['username' => $incoming->username, 'display_name' => $incoming->displayName]);
        }
        $principal->is_admin = $admin;
        $principal->save();

        ($existing ?? new Identity(['principal_id' => $principal->id, 'provider' => $incoming->provider, 'subject' => $incoming->subject]))
            ->absorb($incoming)
            ->save();

        return $principal;
    }

    /**
     * @param  list<ProviderIdentity>  $identities
     *
     * @throws NotAllowed
     */
    private function admin(array $identities): bool
    {
        $admission = $this->allowlist->admission($identities);
        if (! $admission->allowed) {
            throw new NotAllowed('Not on the allowlist.');
        }
        foreach ($identities as $identity) {
            if ($identity->provider === 'oidc' && $identity->adminClaim) {
                return true;
            }
        }

        return $admission->admin;
    }

    private function linkTarget(ProviderIdentity $incoming): ?Principal
    {
        $email = $incoming->verifiedEmail();
        if ($email === null) {
            return null;
        }

        $owners = Identity::query()
            ->where('email_verified', true)
            ->whereRaw('lower(email) = ?', [$email])
            ->distinct()
            ->pluck('principal_id');
        if ($owners->count() > 1) {
            throw new InvalidIdentity('That email is verified on more than one person.');
        }
        $owner = $owners->first();

        return is_string($owner) ? Principal::query()->where('kind', PrincipalKind::Human)->find($owner) : null;
    }

    private function newUsername(ProviderIdentity $incoming): string
    {
        if ($incoming->provider === $this->providers->primary()
            || ! Principal::query()->where('username', $incoming->username)->exists()) {
            return $incoming->username;
        }

        return $incoming->provider.':'.$incoming->username;
    }
}
