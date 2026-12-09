<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Web;

function allowlistAdmin(): Api
{
    return Api::as(Principal::factory()->admin()->create(['username' => 'k.mensah']));
}

beforeEach(function (): void {
    config(['signin.providers' => ['oidc', 'github'], 'signin.allowlist' => ['ops@example.test'], 'signin.admins' => ['github:root']]);
    config(['oidc.client_id' => 'imladris-web', 'services.github.client_id' => 'gh-client']);
});

it('lists the environment entries read-only, then the entries Admins added', function (): void {
    $api = allowlistAdmin();
    $api->post('/api/v1/settings/allowlist', ['kind' => 'username', 'provider' => 'github', 'value' => 'Octo', 'is_admin' => true])->assertCreated();

    $api->get('/api/v1/settings/allowlist')->assertOk()
        ->assertJsonPath('primary', 'oidc')
        ->assertJsonPath('providers', ['oidc', 'github'])
        ->assertJsonPath('entries.0', ['id' => null, 'kind' => 'email', 'provider' => null, 'value' => 'ops@example.test', 'is_admin' => false, 'source' => 'environment', 'version' => null, 'added_by' => null, 'added_at' => null])
        ->assertJsonPath('entries.1.value', 'root')
        ->assertJsonPath('entries.1.is_admin', true)
        ->assertJsonPath('entries.2.source', 'settings')
        ->assertJsonPath('entries.2.value', 'octo')
        ->assertJsonPath('entries.2.provider', 'github')
        ->assertJsonPath('entries.2.added_by', 'k.mensah')
        ->assertJsonPath('entries.2.version', 1);
});

it('is for Admins only', function (string $method, string $uri): void {
    $api = Api::as(Principal::factory()->create());

    $response = $method === 'get' ? $api->get($uri) : $api->post($uri, ['kind' => 'email', 'value' => 'a@b.test']);

    $response->assertForbidden();
})->with([['get', '/api/v1/settings/allowlist'], ['post', '/api/v1/settings/allowlist']]);

it('audits every change and changes the Admin flag only with the current version', function (): void {
    $api = allowlistAdmin();
    $id = $api->post('/api/v1/settings/allowlist', ['kind' => 'email', 'value' => 'Jo@Example.test'])->assertCreated()
        ->assertJsonPath('value', 'jo@example.test')->json('id');
    assert(is_string($id));

    $api->patch('/api/v1/settings/allowlist/'.$id, ['version' => 1, 'is_admin' => true])->assertOk()->assertJsonPath('is_admin', true)->assertJsonPath('version', 2);
    $api->patch('/api/v1/settings/allowlist/'.$id, ['version' => 1, 'is_admin' => false])->assertConflict()
        ->assertJsonPath('current.is_admin', true)->assertJsonPath('current.version', 2);
    $api->delete('/api/v1/settings/allowlist/'.$id.'?version=1')->assertConflict();
    $api->delete('/api/v1/settings/allowlist/'.$id.'?version=2')->assertNoContent();

    $api->get('/api/v1/settings/allowlist')->assertJsonCount(2, 'entries');
    expect(DB::table('audit_log')->where('entity_type', 'allowlist_entries')->orderBy('sequence')->pluck('action')->all())
        ->toBe(['created', 'updated', 'deleted']);
});

it('refuses a malformed or duplicate entry', function (array $body, string $field): void {
    $api = allowlistAdmin();
    $api->post('/api/v1/settings/allowlist', ['kind' => 'username', 'value' => 'alice'])->assertCreated();

    /** @var array<string, mixed> $body */
    $api->post('/api/v1/settings/allowlist', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'not an email' => [['kind' => 'email', 'value' => 'alice'], 'value'],
    'email with a provider' => [['kind' => 'email', 'value' => 'a@b.test', 'provider' => 'github'], 'provider'],
    'unknown kind' => [['kind' => 'group', 'value' => 'x'], 'kind'],
    'blank' => [['kind' => 'username', 'value' => ' '], 'value'],
    'duplicate, any case' => [['kind' => 'username', 'value' => 'Alice'], 'value'],
    'provider prefix in the value' => [['kind' => 'username', 'value' => 'github:alice'], 'value'],
]);

it('lets an entry be re-added once removed', function (): void {
    $api = allowlistAdmin();
    $id = $api->post('/api/v1/settings/allowlist', ['kind' => 'username', 'value' => 'alice'])->json('id');
    assert(is_string($id));
    $api->delete('/api/v1/settings/allowlist/'.$id.'?version=1')->assertNoContent();

    $api->post('/api/v1/settings/allowlist', ['kind' => 'username', 'value' => 'alice'])->assertCreated();
});

it('serves the Settings allowlist page to Admins', function (): void {
    Web::as(Principal::factory()->admin()->create())->get('/settings/allowlist')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Settings/Allowlist')->where('allowlist.primary', 'oidc')->has('allowlist.entries', 2));
    Web::as(Principal::factory()->create())->get('/settings/allowlist')->assertForbidden();
});
