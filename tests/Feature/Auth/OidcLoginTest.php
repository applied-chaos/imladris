<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;

/**
 * @return TestResponse<Response>
 */
function completeOidcLogin(): TestResponse
{
    $redirect = get('/auth/oidc/redirect');
    $redirect->assertRedirectContains(FakeIdentityProvider::ISSUER.'/authorize');
    parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);

    return get('/auth/oidc/callback?'.http_build_query(['code' => 'abc', 'state' => $query['state']]));
}

it('shows a login page that starts the OIDC flow', function (): void {
    FakeIdentityProvider::install();

    get('/login')->assertOk()->assertSee('/auth/oidc/redirect', false);
});

it('creates a human principal from the OIDC claims and signs them in', function (): void {
    FakeIdentityProvider::install(groups: []);

    completeOidcLogin()->assertRedirect('/');

    $principal = Principal::query()->sole();
    expect($principal->username)->toBe('j.okafor')
        ->and($principal->display_name)->toBe('Jo Okafor')
        ->and($principal->kind)->toBe(PrincipalKind::Human)
        ->and($principal->identities()->sole()->only(['provider', 'subject']))->toBe(['provider' => 'oidc', 'subject' => 'sub-1'])
        ->and($principal->is_admin)->toBeFalse();
    assertAuthenticatedAs($principal);
});

it('marks members of the Admin group as admins', function (): void {
    FakeIdentityProvider::install(groups: ['imladris-admins']);

    completeOidcLogin();

    expect(Principal::query()->sole()->is_admin)->toBeTrue();
});

it('syncs the same principal on later logins instead of duplicating it', function (): void {
    $idp = FakeIdentityProvider::install();
    completeOidcLogin();

    $idp->claims = ['sub' => 'sub-1', 'preferred_username' => 'j.okafor', 'name' => 'Jo O.', 'groups' => ['imladris-admins']];
    completeOidcLogin();

    $principal = Principal::query()->sole();
    expect($principal->display_name)->toBe('Jo O.')->and($principal->is_admin)->toBeTrue();
});

it('refuses a login whose username belongs to a different identity', function (): void {
    Principal::factory()->create(['username' => 'j.okafor']);
    FakeIdentityProvider::install(subject: 'sub-1');

    completeOidcLogin()->assertRedirect('/login');

    assertGuest();
    expect(Principal::query()->count())->toBe(1);
});

it('refuses a login with a bad state', function (): void {
    FakeIdentityProvider::install();
    get('/auth/oidc/redirect');

    get('/auth/oidc/callback?code=abc&state=forged')->assertRedirect('/login');

    assertGuest();
});

it('logs out', function (): void {
    FakeIdentityProvider::install();
    completeOidcLogin();
    assertAuthenticated();

    Pest\Laravel\post('/logout')->assertRedirect('/login');

    assertGuest();
});
