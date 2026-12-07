<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Web;

use function Pest\Laravel\get;

/** @return array{lead: Principal, analyst: Principal, viewer: Principal, outsider: Principal, admin: Principal} */
function webScene(): array
{
    config(['broadcasting.default' => 'null']);
    $people = [];
    foreach (['lead', 'analyst', 'viewer', 'outsider'] as $name) {
        $people[$name] = Principal::factory()->create(['username' => $name]);
    }
    $people['admin'] = Principal::factory()->admin()->create(['username' => 'admin']);
    Api::as($people['lead'])->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
        ['username' => 'analyst', 'role' => Role::Analyst->value],
        ['username' => 'viewer', 'role' => Role::Viewer->value],
    ]])->assertCreated();
    Api::as($people['outsider'])->post('/api/incidents', ['title' => 'Other'])->assertCreated();

    return $people;
}

it('sends guests to the login page for every signed-in page', function (string $uri): void {
    webScene();

    get($uri)->assertRedirect('/login');
})->with(['/incidents', '/incidents/INC-0001', '/incidents/INC-0001/members', '/incidents/INC-0001/agents', '/settings']);

it('renders Agent tokens on their own settings page', function (): void {
    Web::as(webScene()['lead'])->get('/incidents/INC-0001/agents')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Agents')
        ->where('members.can_tokens', true)
        ->has('members.tokens', 0));
});

it('sends a signed-in person from the home page to the Incident list', function (): void {
    Web::as(webScene()['lead'])->get('/')->assertRedirect('/incidents');
});

it('lists only the Incidents the caller belongs to, with Lead and default markings', function (): void {
    ['lead' => $lead] = webScene();

    Web::as($lead)->get('/incidents')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Index')
        ->has('incidents', 1)
        ->where('incidents.0.incident.code', 'INC-0001')
        ->where('incidents.0.lead', 'lead')
        ->where('incidents.0.incident.counts.members', 3)
        ->where('defaults.default_tlp', 'AMBER')
        ->where('auth.user.username', 'lead')
        ->where('incident', null));
});

it('hides an Incident from non-members and Admins with 404 and shows it to members', function (): void {
    ['viewer' => $viewer, 'outsider' => $outsider, 'admin' => $admin] = webScene();

    Web::as($outsider)->get('/incidents/INC-0001')->assertNotFound();
    Web::as($admin)->get('/incidents/INC-0001')->assertNotFound();
    Web::as($outsider)->get('/incidents/INC-0001/members')->assertNotFound();
    Web::as($outsider)->get('/incidents/INC-0001/agents')->assertNotFound();
    Web::as($viewer)->get('/incidents/INC-0001')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Overview')
        ->where('incident.incident.code', 'INC-0001')
        ->where('incident.incident.your_role', 'viewer')
        ->where('incident.counts.review', 0)
        ->where('overview.lead', 'lead')
        ->has('overview.members', 3)
        ->where('overview.stats.findings', 0)
        ->where('overview.agents', []));
});

it('shows the Members page to every member but tokens and management only as the role allows', function (): void {
    ['lead' => $lead, 'analyst' => $analyst, 'viewer' => $viewer] = webScene();

    Web::as($viewer)->get('/incidents/INC-0001/members')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Members')
        ->where('members.can_manage', false)->where('members.can_tokens', false)->where('members.tokens', [])
        ->has('members.members', 3));
    Web::as($analyst)->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('members.can_manage', false)->where('members.can_tokens', true));
    Web::as($lead)->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('members.can_manage', true)->where('members.can_tokens', true));
});

it('lists an Agent token on the Overview and Members pages for an Analyst', function (): void {
    ['lead' => $lead, 'analyst' => $analyst] = webScene();
    Api::as($lead)->post('/api/incidents/INC-0001/agent-tokens', ['agent' => 'agent:triage', 'expires_at' => now()->addDays(2)->toIso8601String()])->assertCreated();

    Web::as($analyst)->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('members.tokens.0.agent', 'agent:triage')->where('members.tokens.0.status', 'active'));
    Web::as($analyst)->get('/incidents/INC-0001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('overview.attention.0.kind', 'token_expiring'));
});

it('opens system settings to Admins only', function (): void {
    ['lead' => $lead, 'admin' => $admin] = webScene();

    Web::as($lead)->get('/settings')->assertForbidden();
    Web::as($admin)->get('/settings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Settings/Index')
        ->where('settings.version', 1)
        ->where('inline_threshold_bytes', 67108864));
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

    get('/dev/login/new.person?admin=1&to=/settings')->assertRedirect('/settings');

    expect(Principal::query()->where('username', 'new.person')->firstOrFail()->is_admin)->toBeTrue();
    get('/settings')->assertOk();
    get('/dev/login/new.person?to=//evil.example')->assertRedirect('/incidents');
    expect(Principal::query()->where('username', 'new.person')->firstOrFail()->is_admin)->toBeTrue();
});

it('shares Reverb settings that follow APP_URL and never the app secret', function (string $url, string $host, int $port, string $scheme): void {
    $lead = webScene()['lead'];
    config([
        'app.url' => $url,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'pub-key',
        'broadcasting.connections.reverb.secret' => 'very-secret',
        'broadcasting.connections.reverb.options.host' => 'reverb',
        'broadcasting.connections.reverb.options.port' => '8080',
    ]);

    $response = Web::as($lead)->get('/incidents');
    $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reverb', ['key' => 'pub-key', 'host' => $host, 'port' => $port, 'scheme' => $scheme]));

    expect($response->getContent())->not->toContain('very-secret');
})->with([
    'https on 443' => ['https://imladris.example.org', 'imladris.example.org', 443, 'https'],
    'http on a port' => ['http://localhost:18080', 'localhost', 18080, 'http'],
    'http default port' => ['http://imladris.test', 'imladris.test', 80, 'http'],
]);

it('shares no Reverb settings unless broadcasting is Reverb with a key', function (string $default, ?string $key): void {
    $lead = webScene()['lead'];
    config(['broadcasting.default' => $default, 'broadcasting.connections.reverb.key' => $key]);

    Web::as($lead)->get('/incidents')->assertInertia(fn (AssertableInertia $page) => $page->where('reverb', null));
})->with([['null', 'pub-key'], ['reverb', null], ['reverb', '']]);
