<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\get;

/** GitHub's OAuth app endpoints over Http::fake, enabled as a second provider after OIDC. */
final class FakeGithub
{
    public const string BASE = 'https://github.test';

    public const string API = 'https://api.github.test';

    /** @var array<string, mixed> */
    public array $user;

    /** @var list<array{email: string, primary: bool, verified: bool}> */
    public array $emails;

    private function __construct(string $login, int $id, ?string $email, bool $verified)
    {
        $this->user = ['id' => $id, 'login' => $login, 'name' => ucfirst($login)];
        $this->emails = $email === null ? [] : [['email' => $email, 'primary' => true, 'verified' => $verified]];
    }

    /** Puts `$login` on the allowlist as `github:<login>` unless `$allowed` is false. */
    public static function install(
        string $login = 'octo',
        int $id = 4242,
        ?string $email = null,
        bool $verified = true,
        bool $allowed = true,
    ): self {
        config([
            'signin.providers' => [...array_filter(config()->array('signin.providers', ['oidc']), static fn (mixed $p): bool => is_string($p) && $p !== 'github'), 'github'],
            'services.github' => [
                'client_id' => 'gh-client',
                'client_secret' => 'gh-secret',
                'redirect' => 'http://localhost/auth/github/callback',
                'base_url' => self::BASE,
                'api_url' => self::API,
            ],
        ]);
        if ($allowed) {
            config(['signin.allowlist' => [...config()->array('signin.allowlist', []), 'github:'.$login]]);
        }

        $github = new self($login, $id, $email, $verified);

        Http::fake([
            self::BASE.'/login/oauth/access_token' => fn () => Http::response(['access_token' => 'gho_'.bin2hex(random_bytes(4)), 'token_type' => 'bearer', 'scope' => 'read:user,user:email']),
            self::API.'/user/emails' => fn () => Http::response($github->emails),
            self::API.'/user' => fn () => Http::response($github->user),
        ]);

        return $github;
    }

    /**
     * Runs the browser side of a sign-in through `$provider` and returns the callback response.
     *
     * @return TestResponse<Response>
     */
    public static function signIn(string $provider): TestResponse
    {
        $redirect = get('/auth/'.$provider.'/redirect');
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        return get('/auth/'.$provider.'/callback?'.http_build_query(['code' => 'abc', 'state' => $query['state'] ?? '']));
    }
}
