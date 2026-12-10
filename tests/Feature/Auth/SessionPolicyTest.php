<?php

declare(strict_types=1);

use App\Models\Principal;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\BrowserSession;
use Tests\Support\EnforcedCsrf;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\travel;

it('serves the API from the browser session', function (): void {
    FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();

    $browser->get('/api/v1/me')->assertOk()->assertJson(['username' => 'j.okafor', 'is_admin' => true]);
});

it('rejects anonymous API requests with 401 JSON', function (): void {
    getJson('/api/v1/me')->assertUnauthorized();
});

it('sets the session cookie HttpOnly, Secure and SameSite=Lax', function (): void {
    FakeIdentityProvider::install();
    $cookie = collect(get('/auth/oidc/redirect')->headers->getCookies())
        ->first(fn (Cookie $c): bool => $c->getName() === config('session.cookie'));
    assert($cookie instanceof Cookie);

    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
});

it('does not re-read groups before 15 minutes have passed', function (): void {
    $idp = FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();

    travel(14)->minutes();
    $browser->get('/api/v1/me')->assertOk();

    expect($idp->refreshes)->toBe(0);
});

it('takes admin rights away within 15 minutes of the group change', function (): void {
    $idp = FakeIdentityProvider::install(groups: ['imladris-admins']);
    $browser = BrowserSession::login();
    $idp->claims['groups'] = [];

    travel(16)->minutes();

    $browser->get('/api/v1/me')->assertOk()->assertJson(['is_admin' => false]);
    expect($idp->refreshes)->toBe(1)->and(Principal::query()->sole()->is_admin)->toBeFalse();
});

it('re-reads groups only once per 15 minute window', function (): void {
    $idp = FakeIdentityProvider::install();
    $browser = BrowserSession::login();

    travel(16)->minutes();
    $browser->get('/api/v1/me')->assertOk();
    $browser->get('/api/v1/me')->assertOk();

    expect($idp->refreshes)->toBe(1);
});

it('ends the session when the identity provider refuses the refresh', function (): void {
    $idp = FakeIdentityProvider::install();
    $browser = BrowserSession::login();
    $idp->refreshStatus = 400;

    travel(16)->minutes();

    $browser->get('/api/v1/me')->assertUnauthorized();
    $browser->get('/api/v1/me')->assertUnauthorized();
});

it('ends the session when the person no longer resolves at the identity provider', function (): void {
    $idp = FakeIdentityProvider::install();
    $browser = BrowserSession::login();
    $idp->claims = null;

    travel(16)->minutes();

    $browser->get('/api/v1/me')->assertUnauthorized();
});

it('is configured to expire sessions after 12 hours idle', function (): void {
    expect(config('session.lifetime'))->toBe(720)
        ->and(config('session.expire_on_close'))->toBeFalse();
});

it('expires a busy session 24 hours after login', function (): void {
    FakeIdentityProvider::install();
    $browser = BrowserSession::login();

    foreach (range(1, 4) as $_) {
        travel(6)->hours();
        $response = $browser->get('/api/v1/me');
    }

    $response->assertUnauthorized();
});

describe('CSRF', function (): void {
    beforeEach(function (): void {
        EnforcedCsrf::enable();
    });

    it('rejects a cookie-authenticated write without a CSRF token', function (): void {
        FakeIdentityProvider::install();
        $browser = BrowserSession::login();

        $browser->post('/api/_probe')->assertStatus(419);
    });

    it('accepts a cookie-authenticated write with the CSRF token', function (): void {
        FakeIdentityProvider::install();
        $browser = BrowserSession::login();
        $csrf = app('session.store')->token();

        $browser->post('/api/_probe', headers: ['X-CSRF-TOKEN' => $csrf])->assertOk();
    });
});
