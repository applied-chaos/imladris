<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;

/** The absolute lifetime of a browser login. */
final class OidcSession
{
    private const string STARTED_AT = 'oidc.started_at';

    public function begin(Session $session): void
    {
        $session->put(self::STARTED_AT, Date::now()->getTimestamp());
    }

    public function isPastAbsoluteLimit(Session $session): bool
    {
        $startedAt = $session->get(self::STARTED_AT);

        return ! is_int($startedAt)
            || Date::now()->getTimestamp() - $startedAt >= config()->integer('oidc.session.absolute_minutes') * 60;
    }
}
