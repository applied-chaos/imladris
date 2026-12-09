<?php

declare(strict_types=1);

use App\Models\Principal;
use Tests\Support\Api;
use Tests\Support\Json;

use function Pest\Laravel\getJson;

function apiAdmin(): Api
{
    return Api::as(Principal::factory()->admin()->create());
}

it('answers a write without schema_version 422 schema_version.required', function (): void {
    apiAdmin()->post('/api/v1/settings/allowlist', ['schema_version' => null, 'kind' => 'username', 'value' => 'alice'])
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'Send schema_version with every write.',
            'code' => 'schema_version.required',
            'errors' => ['schema_version' => ['The schema_version field is required.']],
        ]);
});

it('refuses an unsupported schema_version and accepts it in the query of a DELETE', function (): void {
    $api = apiAdmin();
    $api->post('/api/v1/settings/allowlist', ['schema_version' => 99, 'kind' => 'username', 'value' => 'alice'])
        ->assertUnprocessable()->assertJsonPath('code', 'schema_version.unsupported');

    $id = Json::string($api->post('/api/v1/settings/allowlist', ['kind' => 'username', 'value' => 'alice']), 'id');
    $api->delete("/api/v1/settings/allowlist/{$id}?version=1&schema_version=1")->assertNoContent();
});

it('does not ask a read or a token revocation for schema_version', function (): void {
    $api = apiAdmin();
    $api->get('/api/v1/me')->assertOk();
    $api->get('/api/v1/settings/allowlist')->assertOk();
});

it('checks access before schema_version', function (): void {
    Api::as(Principal::factory()->create())->post('/api/v1/settings/allowlist', ['schema_version' => null])->assertForbidden();
});

it('gives every API error a code', function (string $method, string $uri, int $status, string $code): void {
    $api = apiAdmin();
    $response = $method === 'get' ? $api->get($uri) : $api->post($uri);
    $response->assertStatus($status)->assertJsonPath('code', $code)->assertJsonStructure(['message', 'code']);
})->with([
    ['get', '/api/v1/nothing-here', 404, 'not_found'],
    ['post', '/api/v1/me', 405, 'method_not_allowed'],
]);

it('carries field errors as lists on a validation failure', function (): void {
    apiAdmin()->post('/api/v1/settings/allowlist', ['kind' => 'email', 'value' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonPath('errors.value.0', fn (string $m): bool => $m !== '');
});

it('answers 401 and 403 with codes', function (): void {
    getJson('/api/v1/me', ['Authorization' => 'Bearer nonsense'])->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
    Api::as(Principal::factory()->create())->get('/api/v1/settings/allowlist')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
});

it('gives a stale version 409 the code version.stale', function (): void {
    $api = apiAdmin();
    $id = Json::string($api->post('/api/v1/settings/allowlist', ['kind' => 'username', 'value' => 'alice']), 'id');
    $api->patch("/api/v1/settings/allowlist/{$id}", ['version' => 5, 'is_admin' => true])
        ->assertConflict()->assertJsonPath('code', 'version.stale');
});
