<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

final class FakeIdentityProvider
{
    public const string ISSUER = 'https://idp.test';

    /** @var array<string, mixed>|null */
    public ?array $claims;

    public int $refreshStatus = 200;

    public int $refreshes = 0;

    /**
     * @param  array<string, mixed>  $claims
     */
    private function __construct(array $claims)
    {
        $this->claims = $claims;
    }

    /**
     * @param  list<string>  $groups
     */
    public static function install(
        string $username = 'j.okafor',
        array $groups = [],
        string $subject = 'sub-1',
        ?string $email = null,
        bool $emailVerified = true,
        bool $allowlisted = true,
        ?string $picture = null,
    ): self {
        if ($allowlisted) {
            config(['signin.allowlist' => [...config()->array('signin.allowlist', []), $username]]);
        }

        config([
            'oidc.issuer' => self::ISSUER,
            'oidc.client_id' => 'imladris-web',
            'oidc.client_secret' => 'secret',
            'oidc.redirect' => 'http://localhost/auth/oidc/callback',
            'oidc.admin_group' => 'imladris-admins',
        ]);

        $idp = new self([
            'sub' => $subject,
            'preferred_username' => $username,
            'name' => 'Jo Okafor',
            'groups' => $groups,
            ...($picture === null ? [] : ['picture' => $picture]),
            ...($email === null ? [] : ['email' => $email, 'email_verified' => $emailVerified]),
        ]);

        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/authorize',
                'token_endpoint' => self::ISSUER.'/token',
                'userinfo_endpoint' => self::ISSUER.'/userinfo',
            ]),
            self::ISSUER.'/token' => fn (Request $request) => $idp->token($request),
            self::ISSUER.'/userinfo' => fn () => Http::response($idp->claims ?? [], $idp->claims === null ? 401 : 200),
        ]);

        return $idp;
    }

    private function token(Request $request): mixed
    {
        if (($request['grant_type'] ?? null) === 'refresh_token') {
            $this->refreshes++;
            if ($this->refreshStatus !== 200) {
                return Http::response(['error' => 'invalid_grant'], $this->refreshStatus);
            }
        }

        return Http::response([
            'access_token' => 'access-'.bin2hex(random_bytes(4)),
            'refresh_token' => 'refresh-'.bin2hex(random_bytes(4)),
            'token_type' => 'Bearer',
            'expires_in' => 300,
        ]);
    }
}
