<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Principal;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;

/** Server-side state of a browser login: absolute expiry and the periodic group re-read. */
final class OidcSession
{
    private const string STARTED_AT = 'oidc.started_at';

    private const string CHECKED_AT = 'oidc.checked_at';

    private const string REFRESH_TOKEN = 'oidc.refresh_token';

    public function __construct(private readonly OidcClient $client, private readonly SyncPrincipal $sync) {}

    public function begin(Session $session, ?string $refreshToken): void
    {
        $now = Date::now()->getTimestamp();
        $session->put(self::STARTED_AT, $now);
        $session->put(self::CHECKED_AT, $now);
        $this->storeRefreshToken($session, $refreshToken);
    }

    public function isPastAbsoluteLimit(Session $session): bool
    {
        $startedAt = $session->get(self::STARTED_AT);

        return ! is_int($startedAt)
            || Date::now()->getTimestamp() - $startedAt >= config()->integer('oidc.session.absolute_minutes') * 60;
    }

    public function isDueForRecheck(Session $session): bool
    {
        $checkedAt = $session->get(self::CHECKED_AT);

        return ! is_int($checkedAt)
            || Date::now()->getTimestamp() - $checkedAt >= config()->integer('oidc.session.recheck_minutes') * 60;
    }

    /**
     * Re-reads the principal's claims with the stored refresh token. Fails closed: if the provider
     * cannot confirm the person, the session ends.
     */
    public function recheck(Session $session, Principal $principal): bool
    {
        $stored = $session->get(self::REFRESH_TOKEN);
        if (! is_string($stored)) {
            return false;
        }

        try {
            $identity = $this->client->provider()->identityFromRefreshToken(Crypt::decryptString($stored));

            if ($identity->claims->issuer !== $principal->issuer || $identity->claims->subject !== $principal->subject) {
                return false;
            }

            ($this->sync)($identity->claims);
        } catch (RequestException|InvalidIdentity|DecryptException) {
            return false;
        }

        $session->put(self::CHECKED_AT, Date::now()->getTimestamp());
        $this->storeRefreshToken($session, $identity->refreshToken);

        return true;
    }

    private function storeRefreshToken(Session $session, ?string $refreshToken): void
    {
        if ($refreshToken === null) {
            $session->forget(self::REFRESH_TOKEN);
        } else {
            $session->put(self::REFRESH_TOKEN, Crypt::encryptString($refreshToken));
        }
    }
}
