<?php

declare(strict_types=1);

use App\Incidents\Capability;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Incidents;
use Tests\Support\Web;

use function Pest\Laravel\get;

it('sends guests to the login page for every signed-in page', function (string $uri): void {
    get($uri)->assertRedirect('/login');
})->with(['/', '/account', '/settings', '/settings/allowlist']);

it('renders the home page for a signed-in person', function (): void {
    config(['broadcasting.default' => 'null']);

    Web::as(Principal::factory()->create(['username' => 'lead']))->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Home')
        ->where('auth.user.username', 'lead'));
});

it('shares the Capabilities held on at least one Incident, so the top bar hides areas that would refuse', function (): void {
    config(['broadcasting.default' => 'null']);
    $capabilities = static function (Principal $principal): array {
        /** @var array{props: array{auth: array{capabilities: list<string>}}} $page */
        $page = Web::as($principal)->get('/')->assertOk()->viewData('page');

        return $page['props']['auth']['capabilities'];
    };

    expect($capabilities(Principal::factory()->admin()->create()))->not->toContain(Capability::EntityRead->value)
        ->and($capabilities(Incidents::holding(Role::Investigator, Incidents::create())))->toContain(Capability::EntityRead->value, Capability::VulnerabilityRead->value)
        ->and($capabilities(Incidents::holding(Role::ReadOnlyStakeholder, Incidents::create())))->not->toContain(Capability::EntityRead->value);
});

it('opens the allowlist settings to Admins only', function (): void {
    Web::as(Principal::factory()->create())->get('/settings/allowlist')->assertForbidden();
    Web::as(Principal::factory()->admin()->create())->get('/settings')->assertRedirect('/settings/allowlist');
    Web::as(Principal::factory()->admin()->create())->get('/settings/allowlist')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Settings/Allowlist')
        ->has('allowlist.entries'));
});

it('does not register the dev login outside the local environment', function (): void {
    expect(app()->environment('local'))->toBeFalse()
        ->and(Route::has('dev.login'))->toBeFalse();

    get('/dev/login/lead')->assertNotFound();
});

it('registers the dev login in the local environment and signs the person in', function (): void {
    app()->detectEnvironment(static fn (): string => 'local');
    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();

    get('/dev/login/new.person?admin=1&to=/settings/allowlist')->assertRedirect('/settings/allowlist');

    expect(Principal::query()->where('username', 'new.person')->firstOrFail()->is_admin)->toBeTrue();
    get('/settings/allowlist')->assertOk();
    get('/dev/login/new.person?to=//evil.example')->assertRedirect('/');
    expect(Principal::query()->where('username', 'new.person')->firstOrFail()->is_admin)->toBeTrue();
});

it('shares Reverb settings that follow APP_URL and never the app secret', function (string $url, string $host, int $port, string $scheme): void {
    $person = Principal::factory()->create();
    config([
        'app.url' => $url,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'pub-key',
        'broadcasting.connections.reverb.secret' => 'very-secret',
        'broadcasting.connections.reverb.options.host' => 'reverb',
        'broadcasting.connections.reverb.options.port' => '8080',
    ]);

    $response = Web::as($person)->get('/');
    $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reverb', ['key' => 'pub-key', 'host' => $host, 'port' => $port, 'scheme' => $scheme]));

    expect($response->getContent())->not->toContain('very-secret');
})->with([
    'https on 443' => ['https://imladris.example.org', 'imladris.example.org', 443, 'https'],
    'http on a port' => ['http://localhost:18080', 'localhost', 18080, 'http'],
    'http default port' => ['http://imladris.test', 'imladris.test', 80, 'http'],
]);

it('shares no Reverb settings unless broadcasting is Reverb with a key', function (string $default, ?string $key): void {
    $person = Principal::factory()->create();
    config(['broadcasting.default' => $default, 'broadcasting.connections.reverb.key' => $key]);

    Web::as($person)->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('reverb', null));
})->with([['null', 'pub-key'], ['reverb', null], ['reverb', '']]);
