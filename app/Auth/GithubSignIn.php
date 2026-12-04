<?php

declare(strict_types=1);

namespace App\Auth;

use Symfony\Component\HttpFoundation\RedirectResponse;

/** GitHub issues no refresh tokens, so a GitHub identity is rechecked against the allowlist only (ADR 0025). */
final class GithubSignIn implements SignInProvider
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
        return false;
    }

    public function refresh(string $refreshToken): null
    {
        return null;
    }

    private function provider(): GithubProvider
    {
        return new GithubProvider(
            request(),
            config()->string('services.github.client_id'),
            config()->string('services.github.client_secret'),
            SignInProviders::redirectUrl('github'),
            config()->string('services.github.base_url', 'https://github.com'),
            config()->string('services.github.api_url', 'https://api.github.com'),
        );
    }
}
