<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User;
use RuntimeException;

/**
 * GitHub OAuth app sign-in. Socialite's driver fixes the github.com URLs and keeps only a verified primary
 * email; this one takes the URLs from config (GitHub Enterprise Server) and keeps whether the email is verified.
 */
final class GithubProvider extends AbstractProvider
{
    /** @var list<string> */
    protected $scopes = ['read:user', 'user:email'];

    protected $scopeSeparator = ' ';

    public function __construct(
        Request $request,
        string $clientId,
        string $clientSecret,
        string $redirectUrl,
        private readonly string $baseUrl,
        private readonly string $apiUrl,
    ) {
        parent::__construct($request, $clientId, $clientSecret, $redirectUrl);
    }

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

        $token = $this->getAccessTokenResponse($this->getCode())['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new InvalidIdentity('GitHub returned no access token.');
        }

        $user = $this->getUserByToken($token);
        $id = $user['id'] ?? null;
        $login = $user['login'] ?? null;
        if (! (is_int($id) || is_string($id)) || ! is_string($login) || $login === '') {
            throw new InvalidIdentity('GitHub did not return a user id and login.');
        }
        $name = $user['name'] ?? null;
        $primary = $this->primaryEmail($token);

        return new ProviderIdentity(
            provider: 'github',
            subject: (string) $id,
            username: $login,
            displayName: is_string($name) && $name !== '' ? $name : $login,
            email: $primary['email'] ?? null,
            emailVerified: ($primary['verified'] ?? false) === true,
            avatarUrl: is_string($user['avatar_url'] ?? null) ? $user['avatar_url'] : null,
        );
    }

    /**
     * @param  string  $state
     */
    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase(rtrim($this->baseUrl, '/').'/login/oauth/authorize', $state);
    }

    protected function getTokenUrl(): string
    {
        return rtrim($this->baseUrl, '/').'/login/oauth/access_token';
    }

    /**
     * @param  string  $code
     * @return array<mixed>
     */
    public function getAccessTokenResponse($code): array
    {
        /** @var array<string, mixed> $fields */
        $fields = $this->getTokenFields($code);

        return self::jsonArray(Http::timeout(10)->acceptJson()->asForm()->post($this->getTokenUrl(), $fields)->throw()->json());
    }

    /**
     * @param  string  $token
     * @return array<mixed>
     */
    protected function getUserByToken($token): array
    {
        return self::jsonArray($this->api($token, '/user'));
    }

    /**
     * @param  array<mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user);
    }

    /**
     * @return array{email?: string, verified?: bool}
     */
    private function primaryEmail(string $token): array
    {
        foreach (self::jsonArray($this->api($token, '/user/emails')) as $entry) {
            if (is_array($entry) && ($entry['primary'] ?? false) === true && is_string($entry['email'] ?? null)) {
                return ['email' => $entry['email'], 'verified' => ($entry['verified'] ?? false) === true];
            }
        }

        return [];
    }

    private function api(string $token, string $path): mixed
    {
        return Http::timeout(10)
            ->withHeaders(['Accept' => 'application/vnd.github+json'])
            ->withToken($token)
            ->get(rtrim($this->apiUrl, '/').$path)
            ->throw()
            ->json();
    }

    /**
     * @return array<mixed>
     */
    private static function jsonArray(mixed $json): array
    {
        return is_array($json) ? $json : throw new RuntimeException('GitHub returned a non-JSON response.');
    }
}
