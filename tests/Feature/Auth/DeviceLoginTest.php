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
use function Pest\Laravel\travel;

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
    getJson('/api/v1/me', bearer($tokens['access_token']))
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
    getJson('/api/v1/me', bearer($fresh))->assertOk();
});

it('revokes the access and refresh tokens on logout', function (): void {
    $tokens = approvedCliTokens();

    deleteJson('/api/v1/token', headers: bearer($tokens['access_token']))->assertNoContent();

    getJson('/api/v1/me', bearer($tokens['access_token']))->assertUnauthorized();
    postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $tokens['refresh_token'],
        'client_id' => CliClient::ID,
    ])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

it('rejects a garbage bearer token', function (): void {
    getJson('/api/v1/me', bearer('nonsense'))->assertUnauthorized();
});

it('does not CSRF-check bearer requests', function (): void {
    $tokens = approvedCliTokens();
    EnforcedCsrf::enable();

    postJson('/api/_probe', headers: bearer($tokens['access_token']))->assertOk();
});

it('ignores the session cookie when a request carries a bearer token', function (): void {
    FakeIdentityProvider::install();
    $browser = BrowserSession::login();

    $browser->get('/api/v1/me', headers: bearer('nonsense'))->assertUnauthorized();
    $browser->get('/api/v1/me')->assertOk();
});

describe('group re-read for bearer principals', function (): void {
    it('takes admin rights away on the first request after 15 minutes', function (): void {
        $idp = FakeIdentityProvider::install(groups: ['imladris-admins']);
        $browser = BrowserSession::login();
        $device = DeviceLogin::start();
        DeviceLogin::approve($browser, $device['user_code']);
        $token = DeviceLogin::tokens($device['device_code'])['access_token'];
        $idp->claims['groups'] = [];

        travel(14)->minutes();
        getJson('/api/v1/me', bearer($token))->assertOk()->assertJson(['is_admin' => true]);

        travel(2)->minutes();
        getJson('/api/v1/me', bearer($token))->assertOk()->assertJson(['is_admin' => false]);
        expect($idp->refreshes)->toBe(1);
    });

    it('reads groups once per principal, however many sessions and tokens they have', function (): void {
        $idp = FakeIdentityProvider::install();
        $browser = BrowserSession::login();
        $device = DeviceLogin::start();
        DeviceLogin::approve($browser, $device['user_code']);
        $token = DeviceLogin::tokens($device['device_code'])['access_token'];

        travel(16)->minutes();
        getJson('/api/v1/me', bearer($token))->assertOk();
        getJson('/api/v1/me', bearer($token))->assertOk();
        $browser->get('/api/v1/me')->assertOk();

        expect($idp->refreshes)->toBe(1);
    });

    it('revokes the principal tokens when the identity provider refuses the refresh token', function (): void {
        $idp = FakeIdentityProvider::install();
        $browser = BrowserSession::login();
        $device = DeviceLogin::start();
        DeviceLogin::approve($browser, $device['user_code']);
        $tokens = DeviceLogin::tokens($device['device_code']);
        $idp->refreshStatus = 400;

        travel(16)->minutes();
        getJson('/api/v1/me', bearer($tokens['access_token']))->assertUnauthorized();

        $idp->refreshStatus = 200;
        getJson('/api/v1/me', bearer($tokens['access_token']))->assertUnauthorized();
        postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
            'client_id' => CliClient::ID,
        ])->assertStatus(400);
    });

    it('rejects the request but keeps the tokens when the identity provider is unavailable', function (): void {
        $idp = FakeIdentityProvider::install();
        $browser = BrowserSession::login();
        $device = DeviceLogin::start();
        DeviceLogin::approve($browser, $device['user_code']);
        $token = DeviceLogin::tokens($device['device_code'])['access_token'];
        $idp->refreshStatus = 503;

        travel(16)->minutes();
        getJson('/api/v1/me', bearer($token))->assertUnauthorized();

        $idp->refreshStatus = 200;
        getJson('/api/v1/me', bearer($token))->assertOk();
    });
});

it('shows only the outcome once a device is approved', function (): void {
    FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();
    $device = DeviceLogin::start();
    DeviceLogin::approve($browser, $device['user_code']);

    $page = $browser->get('/oauth/device', json: false)->assertOk();
    $page->assertSee('Device authorised')->assertSee('Authorise another device')->assertDontSee('name="user_code"', false);
});

it('shows only the outcome once a device is refused', function (): void {
    FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();
    $device = DeviceLogin::start();
    $page = $browser->get('/oauth/device/authorize?user_code='.$device['user_code'], json: false)->assertOk();
    preg_match('/name="auth_token" value="([^"]+)"/', (string) $page->getContent(), $match);
    assert(isset($match[1]));

    $browser->delete('/oauth/device/authorize', ['auth_token' => $match[1]])->assertRedirect(route('passport.device'));
    $browser->get('/oauth/device', json: false)->assertOk()
        ->assertSee('Device refused')->assertDontSee('name="user_code"', false);
});

it('shows the code form on a direct visit and with a bad code', function (): void {
    FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();

    $browser->get('/oauth/device', json: false)->assertOk()->assertSee('name="user_code"', false);
    $browser->get('/oauth/device/authorize?user_code=NOPE-NOPE', json: false)->assertRedirect(route('passport.device'));
    $browser->get('/oauth/device', json: false)->assertOk()->assertSee('name="user_code"', false);
});
