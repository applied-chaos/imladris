<?php

declare(strict_types=1);

use App\Auth\Allowlist\AllowlistEntry;
use App\Auth\Allowlist\AllowlistKind;
use App\Models\Principal;
use Laravel\Passport\Passport;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\Support\BrowserSession;
use Tests\Support\DeviceLogin;
use Tests\Support\FakeGithub;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\travel;

function allowEntry(AllowlistKind $kind, string $value, bool $admin = false, ?string $provider = null): AllowlistEntry
{
    return AllowlistEntry::query()->create([
        'kind' => $kind,
        'provider' => $provider,
        'value' => $value,
        'is_admin' => $admin,
        'author_id' => Principal::factory()->admin()->create()->id,
    ]);
}

function onlyEnvAllowlist(string ...$names): void
{
    config(['signin.allowlist' => $names, 'signin.admins' => []]);
}

describe('refusals', function (): void {
    it('refuses a person who is not on the allowlist and creates no Principal', function (): void {
        FakeIdentityProvider::install('mallory', groups: ['imladris-admins'], allowlisted: false);
        onlyEnvAllowlist('someone.else');

        FakeGithub::signIn('oidc')->assertForbidden()->assertSee('not allowed to sign in');

        assertGuest();
        expect(Principal::query()->count())->toBe(0);
    });

    it('lets nobody in while the allowlist is empty', function (): void {
        FakeIdentityProvider::install(groups: ['imladris-admins'], allowlisted: false);
        onlyEnvAllowlist();

        FakeGithub::signIn('oidc')->assertForbidden();

        assertGuest();
        expect(Principal::query()->count())->toBe(0);
    });

    it('changes nothing about an existing Principal it refuses', function (): void {
        $idp = FakeIdentityProvider::install(email: 'jo@example.test');
        FakeGithub::signIn('oidc')->assertRedirect('/');
        $before = Principal::query()->sole()->only(['username', 'display_name', 'is_admin', 'updated_at']);

        onlyEnvAllowlist();
        $idp->claims = ['sub' => 'sub-1', 'preferred_username' => 'renamed', 'name' => 'Renamed', 'groups' => ['imladris-admins']];
        FakeGithub::signIn('oidc')->assertForbidden();

        expect(Principal::query()->sole()->only(['username', 'display_name', 'is_admin', 'updated_at']))->toEqual($before);
    });

    it('never matches an email entry with an unverified email', function (string $provider): void {
        FakeIdentityProvider::install(email: 'eve@example.test', emailVerified: false, allowlisted: false);
        FakeGithub::install(email: 'eve@example.test', verified: false, allowlisted: false);
        onlyEnvAllowlist('eve@example.test');

        FakeGithub::signIn($provider)->assertForbidden();

        expect(Principal::query()->count())->toBe(0);
    })->with(['oidc', 'github']);

    it('lets a plain username entry match the primary provider only', function (): void {
        FakeIdentityProvider::install();
        FakeGithub::install('octo', allowlisted: false);
        onlyEnvAllowlist('octo');

        FakeGithub::signIn('github')->assertForbidden();

        onlyEnvAllowlist('github:octo');
        FakeGithub::signIn('github')->assertRedirect('/');
    });

    it('answers 404 for an unknown, disabled or unconfigured provider', function (): void {
        FakeIdentityProvider::install();
        config(['services.gitlab' => ['client_id' => 'id', 'client_secret' => 's', 'redirect' => '/auth/gitlab/callback']]);
        config(['signin.providers' => ['oidc', 'google']]);

        foreach (['nope', 'gitlab', 'google'] as $provider) {
            get('/auth/'.$provider.'/redirect')->assertNotFound();
            get('/auth/'.$provider.'/callback?code=abc&state=x')->assertNotFound();
        }
        expect(Principal::query()->count())->toBe(0);
    });
});

describe('linking by verified email', function (): void {
    it('makes one Principal of two providers asserting the same verified email', function (): void {
        FakeIdentityProvider::install(email: 'Jo@Example.test');
        FakeGithub::install('jo-gh', email: 'jo@example.test');

        FakeGithub::signIn('oidc')->assertRedirect('/');
        FakeGithub::signIn('github')->assertRedirect('/');

        $principal = Principal::query()->sole();
        expect($principal->username)->toBe('j.okafor')
            ->and($principal->identities()->orderBy('provider')->pluck('provider')->all())->toBe(['github', 'oidc']);
        assertAuthenticatedAs($principal);
    });

    it('links in either order, keeping the primary provider username', function (): void {
        FakeIdentityProvider::install(email: 'jo@example.test');
        FakeGithub::install('jo-gh', email: 'jo@example.test');

        FakeGithub::signIn('github')->assertRedirect('/');
        expect(Principal::query()->sole()->username)->toBe('jo-gh');
        FakeGithub::signIn('oidc')->assertRedirect('/');

        expect(Principal::query()->sole()->username)->toBe('j.okafor');
    });

    it('never links on an unverified email', function (bool $oidcVerified, bool $githubVerified): void {
        FakeIdentityProvider::install(email: 'jo@example.test', emailVerified: $oidcVerified);
        FakeGithub::install('jo-gh', email: 'jo@example.test', verified: $githubVerified);

        FakeGithub::signIn('oidc')->assertRedirect('/');
        FakeGithub::signIn('github')->assertRedirect('/');

        expect(Principal::query()->count())->toBe(2);
    })->with([
        'unverified at GitHub' => [true, false],
        'unverified at the IdP' => [false, true],
    ]);

    it('never links an identity from a driver that cannot say the email is verified', function (): void {
        FakeIdentityProvider::install(email: 'jo@example.test');
        config([
            'signin.providers' => ['oidc', 'gitlab'],
            'services.gitlab' => ['client_id' => 'id', 'client_secret' => 's', 'redirect' => '/auth/gitlab/callback'],
            'signin.allowlist' => ['j.okafor', 'gitlab:jo-gl'],
        ]);
        Socialite::fake('gitlab', (new SocialiteUser)->map(['id' => 77, 'nickname' => 'jo-gl', 'name' => 'Jo', 'email' => 'jo@example.test']));

        FakeGithub::signIn('oidc')->assertRedirect('/');
        get('/auth/gitlab/callback?code=abc')->assertRedirect('/');

        expect(Principal::query()->pluck('username')->sort()->values()->all())->toBe(['j.okafor', 'jo-gl']);
    });

    it('gives a non-primary provider username that is taken the provider prefix', function (): void {
        FakeIdentityProvider::install('octo', email: 'first@example.test');
        FakeGithub::install('octo', email: 'second@example.test');

        FakeGithub::signIn('oidc')->assertRedirect('/');
        FakeGithub::signIn('github')->assertRedirect('/');

        expect(Principal::query()->orderBy('username')->pluck('username')->all())->toBe(['github:octo', 'octo']);
    });
});

describe('Admin', function (): void {
    it('makes an Admin of a person whose matching entry has the Admin flag', function (): void {
        FakeIdentityProvider::install(email: 'jo@example.test', allowlisted: false);
        onlyEnvAllowlist();
        allowEntry(AllowlistKind::Email, 'jo@example.test', admin: true);

        BrowserSession::login()->get('/api/v1/me')->assertJson(['username' => 'j.okafor', 'is_admin' => true]);
    });

    it('lets AUTH_ADMINS in as Admins', function (): void {
        FakeGithub::install('octo', allowlisted: false);
        config(['signin.allowlist' => [], 'signin.admins' => ['github:octo']]);

        BrowserSession::login('github')->get('/api/v1/me')->assertJson(['username' => 'octo', 'is_admin' => true]);
    });

    it('takes Admin away at the recheck once the flag is cleared', function (): void {
        FakeGithub::install('octo', allowlisted: false);
        onlyEnvAllowlist();
        $entry = allowEntry(AllowlistKind::Username, 'octo', admin: true, provider: 'github');
        $browser = BrowserSession::login('github');

        $entry->change($entry->version, ['is_admin' => false], Principal::factory()->admin()->create());
        travel(16)->minutes();

        $browser->get('/api/v1/me')->assertOk()->assertJson(['is_admin' => false]);
    });

    it('does not take the OIDC Admin group as Admin for a GitHub-only person', function (): void {
        FakeGithub::install('octo');

        BrowserSession::login('github')->get('/api/v1/me')->assertJson(['is_admin' => false]);
    });
});

describe('recheck', function (): void {
    it('ends sessions and revokes tokens at the next recheck once the entry is removed', function (): void {
        FakeGithub::install('octo', allowlisted: false);
        onlyEnvAllowlist();
        $entry = allowEntry(AllowlistKind::Username, 'octo', provider: 'github');
        $browser = BrowserSession::login('github');
        $device = DeviceLogin::start();
        DeviceLogin::approve($browser, $device['user_code']);
        $tokens = DeviceLogin::tokens($device['device_code']);

        $entry->tombstone($entry->version, Principal::factory()->admin()->create());
        travel(14)->minutes();
        $browser->get('/api/v1/me')->assertOk();
        travel(2)->minutes();

        $browser->get('/api/v1/me')->assertUnauthorized();
        getJson('/api/v1/me', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertUnauthorized();
        expect(Passport::token()->newQuery()->where('revoked', false)->count())->toBe(0);
    });

    it('refuses a bearer token at the recheck once the environment entry goes', function (): void {
        FakeIdentityProvider::install();
        $browser = BrowserSession::login();
        $device = DeviceLogin::start();
        DeviceLogin::approve($browser, $device['user_code']);
        $tokens = DeviceLogin::tokens($device['device_code']);

        onlyEnvAllowlist();
        travel(16)->minutes();

        getJson('/api/v1/me', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertUnauthorized();
        $browser->get('/api/v1/me')->assertUnauthorized();
    });

    it('stops a provider that was switched off from vouching for anyone', function (): void {
        FakeIdentityProvider::install();
        FakeGithub::install('octo');
        $browser = BrowserSession::login('github');

        config(['signin.providers' => ['oidc']]);
        travel(16)->minutes();

        $browser->get('/api/v1/me')->assertUnauthorized();
    });
});

it('lists a sign-in button per enabled provider, primary first', function (): void {
    FakeIdentityProvider::install();
    FakeGithub::install();

    get('/login')->assertOk()->assertSeeInOrder(['/auth/oidc/redirect', '/auth/github/redirect'], false);
});
