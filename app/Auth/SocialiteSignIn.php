<?php

declare(strict_types=1);

namespace App\Auth;

use GuzzleHttp\Exception\GuzzleException;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\SocialiteManager;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Any other Socialite driver, built in or from a SocialiteProviders package, configured under `services.<name>`.
 * Its email counts as verified only where the driver says so (ADR 0025); the rest never link or match by email.
 */
final readonly class SocialiteSignIn implements SignInProvider
{
    /** Drivers whose raw user carries a trustworthy `email_verified`. */
    private const array VERIFIES_EMAIL = ['google'];

    public function __construct(private string $name) {}

    public function redirect(): RedirectResponse
    {
        return $this->driver()->redirect();
    }

    public function identity(): ProviderIdentity
    {
        try {
            $user = $this->driver()->user();
        } catch (GuzzleException $e) {
            throw new InvalidIdentity('The sign-in provider did not answer.', previous: $e);
        }

        $id = (string) $user->getId();
        if ($id === '') {
            throw new InvalidIdentity('The sign-in provider returned no user id.');
        }
        $email = $user->getEmail();
        $username = $user->getNickname() ?: $email ?: $id;
        $raw = method_exists($user, 'getRaw') ? $user->getRaw() : [];

        return new ProviderIdentity(
            provider: $this->name,
            subject: $id,
            username: $username,
            displayName: $user->getName() ?: $username,
            email: $email,
            emailVerified: in_array($this->name, self::VERIFIES_EMAIL, true) && is_array($raw) && ($raw['email_verified'] ?? null) === true,
            avatarUrl: $user->getAvatar() ?: null,
        );
    }

    public function refreshes(): bool
    {
        return false;
    }

    public function refresh(string $refreshToken): null
    {
        return null;
    }

    private function driver(): Provider
    {
        $factory = Socialite::getFacadeRoot();
        // Socialite caches drivers with the request they were built for; under Octane that request is stale.
        if ($factory instanceof SocialiteManager) {
            $factory->forgetDrivers();
        }
        $driver = $factory instanceof Factory ? $factory->driver($this->name) : null;

        return $driver instanceof Provider ? $driver : throw new InvalidIdentity('No Socialite driver named '.$this->name.'.');
    }
}
