<?php

declare(strict_types=1);

use App\Agents\AgentToken;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\ReviewState;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\Support\Api;
use Tests\Support\BrowserSession;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\travel;

function human(string $username): Principal
{
    return Principal::factory()->create(['username' => $username]);
}

/** @return array{lead: Api, analyst: Api, viewer: Api} */
function agentScene(): array
{
    $lead = Api::as(human('lead'));
    human('analyst');
    human('viewer');
    $lead->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
        ['username' => 'analyst', 'role' => 'analyst'],
        ['username' => 'viewer', 'role' => 'viewer'],
    ]])->assertCreated();
    $lead->post('/api/incidents', ['title' => 'Second'])->assertCreated();

    return [
        'lead' => $lead,
        'analyst' => Api::as(Principal::query()->where('username', 'analyst')->firstOrFail()),
        'viewer' => Api::as(Principal::query()->where('username', 'viewer')->firstOrFail()),
    ];
}

/** @return array{api: Api, id: string} */
function issueAgent(Api $by, string $code = 'INC-0001', string $agent = 'agent:triage-bot', int $hours = 48): array
{
    $response = $by->post("/api/incidents/{$code}/agent-tokens", [
        'agent' => $agent,
        'expires_at' => Date::now()->addHours($hours)->toIso8601String(),
    ])->assertCreated();
    $token = $response->json('token');
    assert(is_string($token));
    $id = $response->json('id');
    assert(is_string($id));

    return ['api' => Api::bearer($token), 'id' => $id];
}

it('lets a Lead or Analyst issue a token that works in its one Incident only', function (string $issuer): void {
    $scene = agentScene();
    $issued = $scene[$issuer]->post('/api/incidents/INC-0001/agent-tokens', [
        'agent' => 'agent:triage-bot',
        'expires_at' => Date::now()->addDay()->toIso8601String(),
    ])->assertCreated()
        ->assertJsonPath('agent', 'agent:triage-bot')
        ->assertJsonPath('issued_by', $issuer)
        ->assertJsonPath('status', 'active')
        ->assertJsonPath('use_count', 0);
    $token = $issued->json('token');
    assert(is_string($token));
    $agent = Api::bearer($token);

    $me = $agent->get('/api/me')->assertOk();
    expect($me->json('username'))->toBe('agent:triage-bot')->and($me->json('kind'))->toBe('agent');
    $agent->get('/api/incidents/INC-0001')->assertOk();
    $agent->get('/api/incidents/INC-0002')->assertNotFound();
    $agent->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'x'])->assertForbidden();
    expect(Principal::query()->where('username', 'agent:triage-bot')->firstOrFail()->kind)->toBe(PrincipalKind::Agent);
})->with(['lead', 'analyst']);

it('keeps Viewers, Agents and strangers from issuing tokens', function (): void {
    $scene = agentScene();
    $body = ['agent' => 'agent:x', 'expires_at' => Date::now()->addDay()->toIso8601String()];
    $scene['viewer']->post('/api/incidents/INC-0001/agent-tokens', $body)->assertForbidden();
    $scene['viewer']->get('/api/incidents/INC-0001/agent-tokens')->assertForbidden();

    $agent = issueAgent($scene['lead'])['api'];
    $agent->post('/api/incidents/INC-0001/agent-tokens', $body)->assertForbidden();
    $agent->get('/api/incidents/INC-0001/agent-tokens')->assertForbidden();

    $stranger = Api::as(human('stranger'));
    $stranger->post('/api/incidents/INC-0001/agent-tokens', $body)->assertNotFound();
});

it('validates the agent name and expiry', function (array $body): void {
    /** @var array<string, mixed> $body */
    agentScene()['lead']->post('/api/incidents/INC-0001/agent-tokens', $body)->assertUnprocessable();
})->with([
    'no expiry' => [['agent' => 'agent:x']],
    'past expiry' => [['agent' => 'agent:x', 'expires_at' => '2020-01-01T00:00:00Z']],
    'over 90 days' => fn (): array => [['agent' => 'agent:x', 'expires_at' => Date::now()->addDays(91)->toIso8601String()]],
    'no agent: prefix' => fn (): array => [['agent' => 'x', 'expires_at' => Date::now()->addDay()->toIso8601String()]],
]);

it('refuses to turn a person into an Agent', function (): void {
    $scene = agentScene();
    human('agent:person');
    $scene['lead']->post('/api/incidents/INC-0001/agent-tokens', [
        'agent' => 'agent:person',
        'expires_at' => Date::now()->addDay()->toIso8601String(),
    ])->assertUnprocessable();
});

it('lists tokens, records usage and revokes them with a version', function (): void {
    $scene = agentScene();
    ['api' => $agent, 'id' => $id] = issueAgent($scene['lead']);
    $agent->get('/api/incidents/INC-0001')->assertOk();
    $agent->get('/api/incidents/INC-0001')->assertOk();

    $listed = Api::rows($scene['analyst']->get('/api/incidents/INC-0001/agent-tokens'));
    expect($listed)->toHaveCount(1)
        ->and($listed[0])->toMatchArray(['id' => $id, 'use_count' => 2, 'status' => 'active', 'version' => 1])
        ->and($listed[0]['last_used_at'])->not->toBeNull();

    $scene['lead']->delete("/api/incidents/INC-0001/agent-tokens/{$id}?version=9")->assertConflict()
        ->assertJsonPath('current.id', $id);
    $scene['lead']->delete("/api/incidents/INC-0001/agent-tokens/{$id}")->assertUnprocessable();
    $scene['lead']->delete("/api/incidents/INC-0001/agent-tokens/{$id}?version=1")->assertNoContent();
    $scene['lead']->delete("/api/incidents/INC-0001/agent-tokens/{$id}?version=1")->assertNoContent();

    $agent->get('/api/incidents/INC-0001')->assertUnauthorized();
    $after = Api::rows($scene['lead']->get('/api/incidents/INC-0001/agent-tokens'));
    expect($after[0])->toMatchArray(['status' => 'revoked', 'version' => 2])->and($after[0]['revoked_at'])->not->toBeNull();
    $audit = Api::rows($scene['lead']->get('/api/incidents/INC-0001/audit'));
    expect(array_column($audit, 'entity_type'))->toContain('agent_tokens');
});

it('stops an expired token', function (): void {
    $scene = agentScene();
    ['api' => $agent, 'id' => $id] = issueAgent($scene['lead']);
    Date::setTestNow(Date::now()->addDays(3));

    $agent->get('/api/incidents/INC-0001')->assertUnauthorized();
    Date::setTestNow();
    expect(AgentToken::query()->findOrFail($id)->isActive())->toBeTrue();
});

it('revokes the agent token when the agent logs itself out', function (): void {
    $scene = agentScene();
    ['api' => $agent, 'id' => $id] = issueAgent($scene['lead']);
    $agent->delete('/api/token')->assertNoContent();

    expect(AgentToken::query()->findOrFail($id)->revoked_at)->not->toBeNull();
});

it('rejects an Agent token that was not issued through the grant', function (): void {
    $scene = agentScene();
    $rogue = Principal::factory()->create(['kind' => PrincipalKind::Agent, 'username' => 'agent:rogue']);

    Api::as($rogue)->get('/api/incidents/INC-0001')->assertUnauthorized();
    unset($scene);
});

it('starts agent claims proposed, human claims accepted, and keeps Agents from reviewing', function (): void {
    $scene = agentScene();
    issueAgent($scene['lead']);
    $agentPrincipal = Principal::query()->where('username', 'agent:triage-bot')->firstOrFail();
    $analyst = Principal::query()->where('username', 'analyst')->firstOrFail();

    expect(ReviewState::initialFor($agentPrincipal))->toBe(ReviewState::Proposed)
        ->and(ReviewState::initialFor($analyst))->toBe(ReviewState::Accepted)
        ->and(IncidentAccess::requireReviewer($analyst, 'INC-0001')->role)->toBe(Role::Analyst);

    $agentPrincipal->withAccessToken(new AccessToken(['oauth_access_token_id' => AgentToken::query()->firstOrFail()->passport_token_id]));
    expect(fn () => IncidentAccess::requireReviewer($agentPrincipal, 'INC-0001'))->toThrow(AccessDeniedHttpException::class);
});

it('revokes the tokens a person issued once they drop below Analyst in that Incident', function (): void {
    $scene = agentScene();
    $analyst = Principal::query()->where('username', 'analyst')->firstOrFail();
    ['api' => $issued, 'id' => $issuedId] = issueAgent($scene['analyst']);
    ['api' => $leads, 'id' => $leadsId] = issueAgent($scene['lead']);
    $member = Api::rows($scene['lead']->get('/api/incidents/INC-0001/members'))[1];

    $scene['lead']->patch('/api/incidents/INC-0001/members/analyst', ['version' => $member['version'], 'role' => 'viewer'])->assertOk();

    $issued->get('/api/incidents/INC-0001')->assertUnauthorized();
    $leads->get('/api/incidents/INC-0001')->assertOk();
    expect(AgentToken::query()->findOrFail($issuedId)->revoked_at)->not->toBeNull()
        ->and(AgentToken::query()->findOrFail($leadsId)->revoked_at)->toBeNull();
    $audit = DB::table('audit_log')->where('entity_type', 'agent_tokens')->where('entity_id', $issuedId)->where('action', 'updated')->first();
    expect($audit?->author_id)->toBe(Principal::query()->where('username', 'lead')->firstOrFail()->id)
        ->and($analyst->id)->not->toBeNull();
});

it('keeps the tokens of a person who is demoted from Lead but stays an Analyst', function (): void {
    $scene = agentScene();
    $scene['lead']->patch('/api/incidents/INC-0001/members/viewer', ['version' => 1, 'role' => 'lead'])->assertOk();
    ['api' => $agent, 'id' => $id] = issueAgent($scene['lead']);
    $members = Api::rows($scene['viewer']->get('/api/incidents/INC-0001/members'));
    $lead = collect($members)->firstWhere('username', 'lead');
    assert(is_array($lead));

    $scene['viewer']->patch('/api/incidents/INC-0001/members/lead', ['version' => $lead['version'], 'role' => 'analyst'])->assertOk();

    $agent->get('/api/incidents/INC-0001')->assertOk();
    expect(AgentToken::query()->findOrFail($id)->revoked_at)->toBeNull();
});

it('revokes the tokens a person issued when they are removed from the Incident', function (): void {
    $scene = agentScene();
    ['api' => $agent, 'id' => $id] = issueAgent($scene['analyst']);
    $version = Api::rows($scene['lead']->get('/api/incidents/INC-0001/members'))[1]['version'];
    assert(is_int($version));

    $scene['lead']->delete("/api/incidents/INC-0001/members/analyst?version={$version}")->assertNoContent();

    $agent->get('/api/incidents/INC-0001')->assertUnauthorized();
    expect(AgentToken::query()->findOrFail($id)->revoked_at)->not->toBeNull();
});

it('revokes every token a person issued when the identity provider refuses them', function (): void {
    $idp = FakeIdentityProvider::install();
    $browser = BrowserSession::login();
    $person = Principal::query()->where('username', 'j.okafor')->firstOrFail();
    $api = Api::as($person);
    $api->post('/api/incidents', ['title' => 'One'])->assertCreated();
    $api->post('/api/incidents', ['title' => 'Two'])->assertCreated();
    ['api' => $first, 'id' => $firstId] = issueAgent($api, 'INC-0001');
    ['api' => $second] = issueAgent($api, 'INC-0002', 'agent:other');
    $idp->refreshStatus = 400;

    travel(16)->minutes();
    $browser->get('/api/me')->assertUnauthorized();

    Auth::forgetGuards();
    $first->get('/api/incidents/INC-0001')->assertUnauthorized();
    Auth::forgetGuards();
    $second->get('/api/incidents/INC-0002')->assertUnauthorized();
    expect(AgentToken::query()->whereNull('revoked_at')->count())->toBe(0)
        ->and(AgentToken::query()->findOrFail($firstId)->author_id)->not->toBeNull();
});
