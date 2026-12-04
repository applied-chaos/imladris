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
    private function __construct(private readonly string $token) {}

    public static function as(Principal $principal): self
    {
        $principal->forceFill(['groups_checked_at' => Date::now()])->save();
        $clients = app(ClientRepository::class);
        $clients->createPersonalAccessGrantClient('test', 'principals');

        return new self($principal->createToken('test')->accessToken);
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
        return $this->send(fn (array $h): TestResponse => postJson($uri, $data, $h));
    }

    /**
     * Posts a raw body (an Import Bundle as JSON or NDJSON text).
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
        return $this->send(fn (array $h): TestResponse => post($uri, $data, [...$h, 'Accept' => 'application/json']));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function patch(string $uri, array $data = []): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => patchJson($uri, $data, $h));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $files
     * @return TestResponse<Response>
     */
    public function upload(string $uri, array $data, array $files): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => call('POST', $uri, $data, [], $files, [
            'HTTP_AUTHORIZATION' => $h['Authorization'], 'HTTP_ACCEPT' => 'application/json',
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function put(string $uri, array $data = []): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => putJson($uri, $data, $h));
    }

    /** @return TestResponse<Response> */
    public function delete(string $uri): TestResponse
    {
        return $this->send(fn (array $h): TestResponse => deleteJson($uri, [], $h));
    }

    /**
     * @param  callable(array<string, string>): TestResponse<Response>  $request
     * @return TestResponse<Response>
     */
    private function send(callable $request): TestResponse
    {
        Auth::forgetGuards();

        return $request(['Authorization' => 'Bearer '.$this->token]);
    }
}
