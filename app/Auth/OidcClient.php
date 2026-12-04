<?php

declare(strict_types=1);

namespace App\Auth;

use Laravel\Socialite\Facades\Socialite;

final class OidcClient
{
    /** A fresh provider per call: Socialite's manager caches drivers, which would pin a stale request under Octane. */
    public function provider(): OidcProvider
    {
        $provider = Socialite::buildProvider(OidcProvider::class, [
            'client_id' => config()->string('oidc.client_id'),
            'client_secret' => config()->string('oidc.client_secret'),
            'redirect' => config()->string('oidc.redirect'),
        ]);
        assert($provider instanceof OidcProvider);
        $provider->scopes(config()->array('oidc.scopes'));

        return $provider;
    }
}
