<?php

declare(strict_types=1);

namespace App\Auth;

use Symfony\Component\HttpFoundation\RedirectResponse;

final class OidcSignIn implements SignInProvider
{
    public function redirect(): RedirectResponse
    {
        return $this->provider()->redirect();
    }

    public function identity(): ProviderIdentity
    {
        return $this->provider()->identity();
    }

    public function refreshes(): bool
    {
        return true;
    }

    public function refresh(string $refreshToken): ProviderIdentity
    {
        return $this->provider()->identityFromRefreshToken($refreshToken);
    }

    /** A fresh provider per call: a cached one would pin a stale request under Octane. */
    private function provider(): OidcProvider
    {
        $provider = new OidcProvider(
            request(),
            config()->string('oidc.client_id'),
            config()->string('oidc.client_secret'),
            config()->string('oidc.redirect'),
        );
        $provider->scopes(config()->array('oidc.scopes'));

        return $provider;
    }
}
