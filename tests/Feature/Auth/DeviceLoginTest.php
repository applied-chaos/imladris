<?php

declare(strict_types=1);

use App\Auth\CliClient;
use Illuminate\Support\Facades\Auth;
use Tests\Support\BrowserSession;
use Tests\Support\DeviceLogin;
use Tests\Support\EnforcedCsrf;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * @return array{access_token: string, refresh_token: string, expires_in: int}
 */
function approvedCliTokens(): array
{
    FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();
    $device = DeviceLogin::start();
    DeviceLogin::approve($browser, $device['user_code']);

    return DeviceLogin::tokens($device['device_code']);
}

/**
 * @return array<string, string>
 */
function bearer(string $token): array
{
    // The test app outlives requests, so drop guards that cached the previous request's user.
    Auth::forgetGuards();

    return ['Authorization' => 'Bearer '.$token];
}

it('issues a device code for the CLI client only', function (): void {
    $device = DeviceLogin::start();

    expect($device['user_code'])->not->toBeEmpty()
        ->and($device['verification_uri'])->toEndWith('/oauth/device');

    postJson('/oauth/device/code', ['client_id' => '0198a4e0-0000-7000-8000-000000000bad'])->assertUnauthorized();
});

it('keeps the CLI waiting until a person approves the code', function (): void {
    $device = DeviceLogin::start();

    postJson('/oauth/token', [
        'grant_type' => DeviceLogin::GRANT,
        'device_code' => $device['device_code'],
        'client_id' => CliClient::ID,
    ])->assertBadRequest()->assertJson(['error' => 'authorization_pending']);
});

it('sends an anonymous person to log in before they can approve a code', function (): void {
    $device = DeviceLogin::start();

    Pest\Laravel\get('/oauth/device/authorize?user_code='.$device['user_code'])->assertRedirect('/login');
});

it('gives the CLI short-lived tokens with a refresh token once approved', function (): void {
    $tokens = approvedCliTokens();

    expect($tokens['expires_in'])->toBe(3600)->and($tokens['refresh_token'])->not->toBeEmpty();
    getJson('/api/me', bearer($tokens['access_token']))
        ->assertOk()
        ->assertJson(['username' => 'j.okafor', 'is_admin' => true]);
});

it('refreshes the CLI tokens', function (): void {
    $tokens = approvedCliTokens();

    $fresh = postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $tokens['refresh_token'],
        'client_id' => CliClient::ID,
    ])->assertOk()->json('access_token');
    assert(is_string($fresh));

    expect($fresh)->not->toBe($tokens['access_token']);
    getJson('/api/me', bearer($fresh))->assertOk();
});

it('revokes the access and refresh tokens on logout', function (): void {
    $tokens = approvedCliTokens();

    deleteJson('/api/token', headers: bearer($tokens['access_token']))->assertNoContent();

    getJson('/api/me', bearer($tokens['access_token']))->assertUnauthorized();
    postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $tokens['refresh_token'],
        'client_id' => CliClient::ID,
    ])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

it('rejects a garbage bearer token', function (): void {
    getJson('/api/me', bearer('nonsense'))->assertUnauthorized();
});

it('does not CSRF-check bearer requests', function (): void {
    $tokens = approvedCliTokens();
    EnforcedCsrf::enable();

    postJson('/api/_probe', headers: bearer($tokens['access_token']))->assertOk();
});

it('ignores the session cookie when a request carries a bearer token', function (): void {
    FakeIdentityProvider::install();
    $browser = BrowserSession::login();

    $browser->get('/api/me', headers: bearer('nonsense'))->assertUnauthorized();
    $browser->get('/api/me')->assertOk();
});
