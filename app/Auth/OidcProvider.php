<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User;
use RuntimeException;

/**
 * Generic OIDC authorisation code provider. Endpoints come from discovery; all HTTP goes through the
 * Http facade so a single place (and one fake in tests) covers the identity provider.
 */
final class OidcProvider extends AbstractProvider
{
    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    /**
     * @throws InvalidStateException
     * @throws RequestException
     * @throws InvalidIdentity
     */
    public function identity(): ProviderIdentity
    {
        if ($this->hasInvalidState()) {
            throw new InvalidStateException;
        }

        return $this->identityFrom($this->getAccessTokenResponse($this->getCode()), null);
    }

    /**
     * @throws RequestException
     * @throws InvalidIdentity
     */
    public function identityFromRefreshToken(string $refreshToken): ProviderIdentity
    {
        return $this->identityFrom($this->getRefreshTokenResponse($refreshToken), $refreshToken);
    }

    /**
     * @param  string  $state
     */
    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase(self::endpoint('authorization_endpoint'), $state);
    }

    protected function getTokenUrl(): string
    {
        return self::endpoint('token_endpoint');
    }

    /**
     * @param  string  $code
     * @return array<mixed>
     */
    public function getAccessTokenResponse($code): array
    {
        return $this->tokenRequest($this->getTokenFields($code));
    }

    /**
     * @param  string  $refreshToken
     * @return array<mixed>
     */
    protected function getRefreshTokenResponse($refreshToken): array
    {
        return $this->tokenRequest([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);
    }

    /**
     * @param  string  $token
     * @return array<mixed>
     */
    protected function getUserByToken($token): array
    {
        return self::jsonObject(
            Http::timeout(10)->withToken($token)->get(self::endpoint('userinfo_endpoint'))->throw()->json(),
        );
    }

    /**
     * @param  array<mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user);
    }

    /**
     * @param  array<mixed>  $response
     *
     * @throws RequestException
     * @throws InvalidIdentity
     */
    private function identityFrom(array $response, ?string $previousRefreshToken): ProviderIdentity
    {
        $accessToken = $response['access_token'] ?? null;
        if (! is_string($accessToken)) {
            throw new InvalidIdentity('The identity provider returned no access token.');
        }

        $refreshToken = $response['refresh_token'] ?? $previousRefreshToken;

        return self::identityFromUserinfo(
            $this->getUserByToken($accessToken),
            is_string($refreshToken) ? $refreshToken : null,
            self::idTokenClaims($response['id_token'] ?? null),
        );
    }

    /**
     * The ID token came straight from the token endpoint over TLS, so its signature need not be checked (OIDC Core 3.1.3.7);
     * only `amr` and `acr` are read from it, and only to decide whether to admit.
     *
     * @return array<mixed>
     */
    private static function idTokenClaims(mixed $idToken): array
    {
        $payload = is_string($idToken) ? (explode('.', $idToken)[1] ?? '') : '';
        $json = base64_decode(strtr($payload, '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : [];
    }

    /**
     * @param  array<mixed>  $userinfo
     * @param  array<mixed>  $idToken
     *
     * @throws InvalidIdentity
     */
    private static function identityFromUserinfo(array $userinfo, ?string $refreshToken, array $idToken): ProviderIdentity
    {
        $subject = $userinfo['sub'] ?? null;
        $username = Arr::get($userinfo, config()->string('oidc.username_claim'));

        if (! is_string($subject) || $subject === '' || ! is_string($username) || $username === '') {
            throw new InvalidIdentity('The identity provider did not return a subject and username.');
        }

        $groups = Arr::get($userinfo, config()->string('oidc.groups_claim'), []);
        $name = $userinfo['name'] ?? null;
        $email = $userinfo['email'] ?? null;

        return new ProviderIdentity(
            provider: 'oidc',
            subject: $subject,
            username: $username,
            displayName: is_string($name) && $name !== '' ? $name : $username,
            email: is_string($email) ? $email : null,
            emailVerified: ($userinfo['email_verified'] ?? null) === true,
            adminClaim: is_array($groups) && in_array(config()->string('oidc.admin_group'), $groups, true),
            refreshToken: $refreshToken,
            avatarUrl: is_string($userinfo['picture'] ?? null) ? $userinfo['picture'] : null,
            assurance: Assurance::fromClaims([...$userinfo, ...array_intersect_key($idToken, ['amr' => 1, 'acr' => 1])]),
        );
    }

    /**
     * @param  array<mixed>  $fields
     * @return array<mixed>
     *
     * @throws RequestException
     */
    private function tokenRequest(array $fields): array
    {
        return self::jsonObject(Http::timeout(10)
            ->withBody(http_build_query($fields), 'application/x-www-form-urlencoded')
            ->post($this->getTokenUrl())
            ->throw()
            ->json());
    }

    private static function endpoint(string $name): string
    {
        $endpoint = Arr::get(self::discovery(), $name);

        return is_string($endpoint) ? $endpoint : throw new RuntimeException("OIDC discovery has no {$name}.");
    }

    /**
     * @return array<mixed>
     */
    private static function discovery(): array
    {
        $issuer = rtrim(config()->string('oidc.issuer'), '/');

        return self::jsonObject(Cache::remember(
            'oidc:discovery:'.$issuer,
            now()->addHour(),
            static fn (): mixed => Http::timeout(10)->get($issuer.'/.well-known/openid-configuration')->throw()->json(),
        ));
    }

    /**
     * @return array<mixed>
     */
    private static function jsonObject(mixed $json): array
    {
        return is_array($json) ? $json : throw new RuntimeException('The identity provider returned a non-JSON-object response.');
    }
}
