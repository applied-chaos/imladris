<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

final class TokenRevocation
{
    /** Revokes the access token and its refresh token together. */
    public static function revoke(string $tokenId): void
    {
        DB::transaction(static function () use ($tokenId): void {
            Passport::refreshToken()->newQuery()->where('access_token_id', $tokenId)->update(['revoked' => true]);
            Passport::token()->newQuery()->whereKey($tokenId)->update(['revoked' => true]);
        });
    }
}
