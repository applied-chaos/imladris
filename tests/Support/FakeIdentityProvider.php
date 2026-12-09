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

    /** @var list<string>|null `amr` the ID token carries; null leaves the claim out */
    public ?array $amr = null;

    public ?string $acr = null;

    /**
     * @param  array<string, mixed>  $claims
     */
    private function __construct(array $claims)
    {
        $this->claims = $claims;
    }

    /**
     * @param  list<string>  $groups
     * @param  list<string>|null  $amr
     */
    public static function install(
        string $username = 'j.okafor',
        array $groups = [],
        string $subject = 'sub-1',
        ?string $email = null,
        bool $emailVerified = true,
        bool $allowlisted = true,
        ?string $picture = null,
        ?array $amr = null,
        ?string $acr = null,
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

        $idp->amr = $amr;
        $idp->acr = $acr;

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
            ...$this->idToken(),
            'access_token' => 'access-'.bin2hex(random_bytes(4)),
            'refresh_token' => 'refresh-'.bin2hex(random_bytes(4)),
            'token_type' => 'Bearer',
            'expires_in' => 300,
        ]);
    }

    /**
     * @return array{id_token?: string}
     */
    private function idToken(): array
    {
        if ($this->amr === null && $this->acr === null) {
            return [];
        }
        $claims = array_filter(['iss' => self::ISSUER, 'sub' => $this->claims['sub'] ?? null, 'amr' => $this->amr, 'acr' => $this->acr], static fn (mixed $v): bool => $v !== null);
        $segment = static fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return ['id_token' => $segment(['alg' => 'none']).'.'.$segment($claims).'.'];
    }
}
