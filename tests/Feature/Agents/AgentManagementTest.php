<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\FakeGithub;
use Tests\Support\FakeIdentityProvider;
use Tests\Support\Json;
use Tests\Support\Web;

use function Pest\Laravel\assertGuest;

it('lets an Administrator create an Agent, issue a token that works once, and revoke it', function (): void {
    $api = Api::asAdmin('root');

    $created = $api->post('/api/v1/agents', ['username' => 'triage-bot', 'display_name' => 'Triage bot'])->assertCreated();
    $agentId = Json::string($created, 'id');
    expect($created->json())->toMatchArray(['username' => 'triage-bot', 'active_tokens' => 0, 'open_runs' => 0])
        ->and(Principal::query()->findOrFail($agentId)->kind)->toBe(PrincipalKind::Agent);

    $issued = $api->post("/api/v1/agents/{$agentId}/tokens", ['name' => 'laptop', 'scopes' => ['agent:read']])->assertCreated();
    $secret = Json::string($issued, 'token');
    $tokenId = Json::string($issued, 'details.id');
    expect($issued->json('details.scopes'))->toBe(['agent:read']);

    Api::bearer($secret)->get('/api/v1/me')->assertOk()->assertJson(['username' => 'triage-bot', 'kind' => 'agent', 'is_admin' => false]);

    $listed = $api->get("/api/v1/agents/{$agentId}/tokens")->assertOk();
    expect($listed->json('data.0.name'))->toBe('laptop')->and($listed->getContent())->not->toContain($secret)
        ->and($api->get('/api/v1/agents')->json('data.0.active_tokens'))->toBe(1);

    $api->delete("/api/v1/agents/{$agentId}/tokens/{$tokenId}")->assertNoContent();
    $api->delete("/api/v1/agents/{$agentId}/tokens/{$tokenId}")->assertNoContent();
    Api::bearer($secret)->get('/api/v1/me')->assertUnauthorized();
    expect($api->get('/api/v1/agents')->json('data.0.active_tokens'))->toBe(0);
});

it('keeps Agent management to Administrators, before validating', function (): void {
    $person = Principal::factory()->create();
    $agent = Agents::create();
    $api = Api::as($person);

    $api->get('/api/v1/agents')->assertForbidden();
    $api->post('/api/v1/agents', [])->assertForbidden();
    $api->post("/api/v1/agents/{$agent->id}/tokens", [])->assertForbidden();
    Agents::api($agent)->get('/api/v1/agents')->assertForbidden();
});

it('validates an Agent and its token', function (): void {
    $api = Api::asAdmin('root');
    Agents::create('taken');

    $api->post('/api/v1/agents', ['username' => 'taken', 'display_name' => 'X'])->assertUnprocessable();
    $api->post('/api/v1/agents', ['username' => 'Bad Name', 'display_name' => 'X'])->assertUnprocessable();
    $agent = Agents::create('other');
    $api->post("/api/v1/agents/{$agent->id}/tokens", ['name' => 't', 'scopes' => ['nonsense']])->assertUnprocessable();
    $api->post("/api/v1/agents/{$agent->id}/tokens", ['name' => 't', 'scopes' => []])->assertUnprocessable();
    $person = Principal::factory()->create();
    $api->post("/api/v1/agents/{$person->id}/tokens", ['name' => 't', 'scopes' => ['agent:read']])->assertNotFound();
});

it('never gives an Agent a browser session', function (): void {
    $agent = Agents::create();

    Web::as($agent)->get('/')->assertRedirect('/login');
    assertGuest();
});

it('does not let a person sign in as an Agent by taking its username', function (): void {
    $agent = Agents::create('j.okafor');
    FakeIdentityProvider::install('j.okafor', groups: ['imladris-admins']);

    FakeGithub::signIn('oidc')->assertRedirect('/login');

    assertGuest();
    expect(Principal::query()->count())->toBe(1)
        ->and($agent->refresh()->is_admin)->toBeFalse()
        ->and(DB::table('principal_identities')->count())->toBe(0);
});

it('does not recheck Agents against identities or the allowlist, however old their token', function (): void {
    $agent = Agents::create();
    $api = Agents::api($agent, 'agent:read');
    $agent->forceFill(['groups_checked_at' => null])->save();

    $api->get('/api/v1/me')->assertOk();
    $agent->forceFill(['groups_checked_at' => now()->subDay()])->save();
    $api->get('/api/v1/me')->assertOk();
    expect(DB::table('oauth_access_tokens')->where('user_id', $agent->id)->where('revoked', true)->count())->toBe(0);
});

it('gives Agents no profile or avatar', function (): void {
    $api = Agents::api(Agents::create(), 'agent:write');

    $api->get('/api/v1/account')->assertForbidden();
    $api->patch('/api/v1/account', ['preferred_name' => 'x'])->assertForbidden();
});

it('audits Agent creation and every token issue and revoke, never the secret', function (): void {
    $root = Principal::factory()->admin()->create(['username' => 'root']);
    $api = Api::as($root);
    $agentId = Json::string($api->post('/api/v1/agents', ['username' => 'audit-bot', 'display_name' => 'Audit bot'])->assertCreated(), 'id');
    $issued = $api->post("/api/v1/agents/{$agentId}/tokens", ['name' => 'ci', 'scopes' => ['agent:write']])->assertCreated();
    $tokenId = Json::string($issued, 'details.id');
    $api->delete("/api/v1/agents/{$agentId}/tokens/{$tokenId}")->assertNoContent();
    $api->delete("/api/v1/agents/{$agentId}/tokens/{$tokenId}")->assertNoContent();

    $rows = DB::table('audit_log')->where('entity_type', 'principals')->where('entity_id', $agentId)->orderBy('sequence')->get();
    expect($rows->pluck('action')->all())->toBe(['created', 'token_issued', 'token_revoked'])
        ->and($rows->pluck('author_id')->unique()->all())->toBe([$root->id])
        ->and($rows->toJson())->toContain($tokenId)
        ->and(str_contains($rows->toJson(), Json::string($issued, 'token')))->toBeFalse();
});
