<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withUnencryptedCookies;

/** Drives the real sign-in through a provider (OIDC by default) and carries the resulting session cookies, as a browser would. */
final class BrowserSession
{
    /**
     * @param  array<string, string>  $cookies
     */
    private function __construct(private array $cookies) {}

    public static function login(string $provider = 'oidc'): self
    {
        $redirect = get('/auth/'.$provider.'/redirect');
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        withUnencryptedCookies(self::cookiesFrom($redirect));
        $callback = get('/auth/'.$provider.'/callback?'.http_build_query(['code' => 'abc', 'state' => $query['state']]));
        $callback->assertRedirect('/');

        return new self([...self::cookiesFrom($redirect), ...self::cookiesFrom($callback)]);
    }

    /**
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function get(string $uri, bool $json = true, array $headers = []): TestResponse
    {
        return $this->send(fn (): TestResponse => $json ? getJson($uri, $headers) : get($uri, $headers));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function post(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->send(fn (): TestResponse => postJson($uri, $data, $headers));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    public function delete(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->send(fn (): TestResponse => deleteJson($uri, $data, $headers));
    }

    /**
     * @param  callable(): TestResponse<Response>  $request
     * @return TestResponse<Response>
     */
    private function send(callable $request): TestResponse
    {
        // The test app outlives requests, so drop guards that cached the previous request's user.
        Auth::forgetGuards();
        withUnencryptedCookies($this->cookies);
        $response = $request();
        $this->cookies = [...$this->cookies, ...self::cookiesFrom($response)];

        return $response;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, string>
     */
    private static function cookiesFrom(TestResponse $response): array
    {
        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $cookies;
    }
}
