<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Principal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\call;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/** A Principal calling the JSON API with a real Passport bearer token. */
final class Api
{
    /** @param array<string, string> $headers */
    private function __construct(private readonly string $token, private readonly array $headers = []) {}

    /** The same caller, sending `Idempotency-Key: $key` on every request. */
    public function idempotent(string $key): self
    {
        return new self($this->token, [...$this->headers, 'Idempotency-Key' => $key]);
    }

    /** The same caller, naming Agent Run `$runId` on every request. */
    public function inRun(string $runId): self
    {
        return new self($this->token, [...$this->headers, 'Agent-Run' => $runId]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function versioned(array $data): array
    {
        return array_key_exists('schema_version', $data) ? $data : ['schema_version' => 1, ...$data];
    }

    /** @param list<string> $scopes the token's scopes; an Agent's token needs `agent:read` or `agent:write` */
    public static function as(Principal $principal, array $scopes = []): self
    {
        $principal->forceFill(['groups_checked_at' => Date::now()])->save();
        $clients = app(ClientRepository::class);
        $clients->createPersonalAccessGrantClient('test', 'principals');

        return new self($principal->createToken('test', $scopes)->accessToken);
    }

    /** An Admin with a token; `$username` only when the test reads it back. */
    public static function asAdmin(?string $username = null): self
    {
        return self::as(Principal::factory()->admin()->create($username === null ? [] : ['username' => $username]));
    }

    public static function bearer(string $token): self
    {
        return new self($token);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>>
     */
    public static function rows(TestResponse $response): array
    {
        $rows = $response->json();
        assert(is_array($rows) && array_is_list($rows));

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /** @return TestResponse<Response> */
    public function get(string $uri): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => getJson($uri, $h));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function post(string $uri, array $data = []): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => postJson($uri, self::versioned($data), $h));
    }

    /**
     * Posts a raw body (JSON or NDJSON text).
     *
     * @return TestResponse<Response>
     */
    public function postRaw(string $uri, string $body, string $contentType = 'application/json'): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => call('POST', $uri, [], [], [], [
            'HTTP_AUTHORIZATION' => $h['Authorization'], 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => $contentType,
        ], $body));
    }

    /**
     * Multipart form post; files in `$data` are sent as uploads.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function postFile(string $uri, array $data): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => post($uri, self::versioned($data), [...$h, 'Accept' => 'application/json']));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function patch(string $uri, array $data = []): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => patchJson($uri, self::versioned($data), $h));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $files
     * @return TestResponse<Response>
     */
    public function upload(string $uri, array $data, array $files): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => call('POST', $uri, self::versioned($data), [], $files, [
            'HTTP_AUTHORIZATION' => $h['Authorization'], 'HTTP_ACCEPT' => 'application/json',
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function put(string $uri, array $data = []): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => putJson($uri, self::versioned($data), $h));
    }

    /** @return TestResponse<Response> */
    public function delete(string $uri): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => deleteJson($uri, str_contains($uri, 'schema_version') ? [] : self::versioned([]), $h));
    }

    /**
     * @param  callable(array<string, string>): TestResponse<Response>  $request
     * @return TestResponse<Response>
     */
    private function send(callable $request): TestResponse
    {
        Auth::forgetGuards();

        return $request([...$this->headers, 'Authorization' => 'Bearer '.$this->token]);
    }
}
