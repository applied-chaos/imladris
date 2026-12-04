<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Http\Client\RequestException;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;

interface SignInProvider
{
    public function redirect(): RedirectResponse;

    /**
     * The identity behind the current callback request.
     *
     * @throws InvalidStateException
     * @throws RequestException
     * @throws InvalidIdentity
     */
    public function identity(): ProviderIdentity;

    /** Whether this provider issues refresh tokens, so a recheck can ask it again (ADR 0014). */
    public function refreshes(): bool;

    /**
     * Re-reads the identity with a stored refresh token, or null when this provider issues none.
     *
     * @throws RequestException
     * @throws InvalidIdentity
     */
    public function refresh(string $refreshToken): ?ProviderIdentity;
}
