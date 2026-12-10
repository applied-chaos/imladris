<?php

declare(strict_types=1);

use App\Agents\AgentRun;
use App\Agents\RunClosure;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Incidents\Standing;
use App\Models\Principal;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;

use function Pest\Laravel\travel;

/**
 * An Agent that holds Investigator on a new Incident, so a sub-incident is a write it may make.
 *
 * @return array{Principal, Incident, string}
 */
function writingAgent(): array
{
    $incident = Incidents::create();
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Investigator);

    return [$agent, $incident, "/api/v1/incidents/{$incident->reference}/sub-incidents"];
}

it('opens a Run, lists it and closes it explicitly', function (): void {
    $agent = Agents::create();
    $api = Agents::api($agent)->idempotent('open-1');

    $run = $api->post('/api/v1/agent-runs', ['model' => 'claude-x', 'tools' => ['imladris', 'jq'], 'purpose' => 'Triage alerts'])->assertCreated();
    $id = Json::string($run, 'id');
    expect($run->json())->toMatchArray(['agent' => $agent->username, 'model' => 'claude-x', 'tools' => ['imladris', 'jq'], 'closed_at' => null, 'close_reason' => null]);

    Agents::api($agent)->get('/api/v1/agent-runs')->assertOk()->assertJsonCount(1, 'data');
    $closed = Agents::api($agent)->idempotent('close-1')->post("/api/v1/agent-runs/{$id}/close")->assertOk();
    expect($closed->json('close_reason'))->toBe('explicit')->and($closed->json('closed_at'))->not->toBeNull();

    $again = Agents::api($agent)->idempotent('close-2')->post("/api/v1/agent-runs/{$id}/close")->assertOk();
    expect($again->json('closed_at'))->toBe($closed->json('closed_at'));
});

it('opens a Run on an Incident only with run.record there', function (): void {
    $incident = Incidents::create();
    $agent = Agents::create();
    $body = ['model' => 'm', 'purpose' => 'p', 'incident' => $incident->reference];

    Agents::api($agent)->idempotent('a')->post('/api/v1/agent-runs', $body)->assertForbidden();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::api($agent)->idempotent('b')->post('/api/v1/agent-runs', $body)->assertCreated();

    expect($run->json('incident_reference'))->toBe($incident->reference);
});

it('requires the Idempotency-Key on every Run request and every Agent write', function (): void {
    [$agent, , $uri] = writingAgent();
    $run = Agents::openRun($agent);

    Agents::api($agent)->post('/api/v1/agent-runs', ['model' => 'm', 'purpose' => 'p'])->assertUnprocessable()->assertJson(['code' => 'idempotency.required']);
    Agents::api($agent)->inRun($run->id)->post($uri, ['title' => 'Sub'])->assertUnprocessable()->assertJson(['code' => 'idempotency.required']);
});

it('does not store the refusal for a missing Run, so a retry after opening one succeeds', function (): void {
    [$agent, , $uri] = writingAgent();
    $api = Agents::api($agent)->idempotent('same-key');

    $api->post($uri, ['title' => 'Sub'])->assertUnprocessable()->assertJson(['code' => 'run.required']);
    $api->inRun(Agents::openRun($agent)->id)->post($uri, ['title' => 'Sub'])->assertCreated();
});

it('refuses an Agent write without a Run, with an unknown Run or with a closed Run', function (): void {
    [$agent, , $uri] = writingAgent();
    $api = Agents::api($agent)->idempotent('w');

    $api->post($uri, ['title' => 'Sub'])->assertUnprocessable()->assertJson(['code' => 'run.required']);
    $api->inRun('not-a-uuid')->post($uri, ['title' => 'Sub'])->assertUnprocessable()->assertJson(['code' => 'run.unknown']);
    $api->inRun(Str::uuid()->toString())->post($uri, ['title' => 'Sub'])->assertUnprocessable()->assertJson(['code' => 'run.unknown']);

    $someoneElses = Agents::openRun(Agents::create('other-bot'));
    $api->inRun($someoneElses->id)->post($uri, ['title' => 'Sub'])->assertUnprocessable()->assertJson(['code' => 'run.unknown']);

    $closed = Agents::openRun($agent);
    $closed->close(RunClosure::Explicit);
    $api->inRun($closed->id)->post($uri, ['title' => 'Sub'])->assertConflict()->assertJson(['code' => 'run.closed']);
    expect(DB::table('incidents')->count())->toBe(1);
});

it('accepts an Agent write in an open Run and replays it for the same key', function (): void {
    [$agent, , $uri] = writingAgent();
    $run = Agents::openRun($agent);
    $api = Agents::api($agent)->inRun($run->id)->idempotent('sub-1');

    $first = $api->post($uri, ['title' => 'Sub'])->assertCreated();
    $second = $api->post($uri, ['title' => 'Sub'])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json('id'))->toBe($first->json('id'))->and(DB::table('incidents')->count())->toBe(2);
});

it('lets an Agent read without a Run or a key', function (): void {
    [$agent] = writingAgent();

    Agents::api($agent)->get('/api/v1/incidents')->assertOk()->assertJsonCount(1, 'data');
});

it('shows an Agent only the Incidents it holds the Agent Role on', function (): void {
    $mine = Incidents::create('Mine');
    $other = Incidents::create('Other');
    $agent = Agents::create();
    Incidents::grant($agent, $mine, Role::Agent);
    $api = Agents::api($agent, 'agent:read');

    $titles = array_column(Json::rows($api->get('/api/v1/incidents')->assertOk(), 'data'), 'title');
    expect($titles)->toBe(['Mine']);
    $api->get("/api/v1/incidents/{$mine->reference}")->assertOk();
    $api->get("/api/v1/incidents/{$other->reference}")->assertForbidden();
});

it('holds a read token to reads', function (): void {
    [$agent, , $uri] = writingAgent();
    $run = Agents::openRun($agent);

    $read = Agents::api($agent, 'agent:read');
    $read->get('/api/v1/incidents')->assertOk();
    $read->inRun($run->id)->idempotent('r')->post($uri, ['title' => 'Sub'])->assertForbidden()->assertJson(['code' => 'token.scope']);
    Api::as($agent, [])->get('/api/v1/incidents')->assertForbidden()->assertJson(['code' => 'token.scope']);
});

it('treats a Run idle for 24 hours as closed, and a request keeps it alive', function (): void {
    [$agent, , $uri] = writingAgent();
    $run = Agents::openRun($agent);
    $write = fn (string $key) => Agents::api($agent)->inRun($run->id)->idempotent($key)->post($uri, ['title' => 'Sub']);

    travel(23)->hours();
    $write('a')->assertCreated();
    travel(23)->hours();
    $write('b')->assertCreated();
    travel(25)->hours();
    $write('c')->assertConflict()->assertJson(['code' => 'run.closed']);

    expect($run->refresh()->close_reason)->toBe(RunClosure::Idle);
});

it('sweeps idle Runs on the schedule and leaves recent and closed ones alone', function (): void {
    $agent = Agents::create();
    $stale = Agents::openRun($agent, now()->subHours(30)->toIso8601String());
    $recent = Agents::openRun($agent, now()->subHours(2)->toIso8601String());
    $done = Agents::openRun($agent, now()->subHours(40)->toIso8601String());
    $done->close(RunClosure::Explicit);

    expect(Artisan::call('agent-runs:close-idle'))->toBe(0)->and(Artisan::call('agent-runs:close-idle'))->toBe(0);

    expect($stale->refresh()->close_reason)->toBe(RunClosure::Idle)
        ->and($recent->refresh()->isOpen())->toBeTrue()
        ->and($done->refresh()->close_reason)->toBe(RunClosure::Explicit)
        ->and(AgentRun::query()->idle()->count())->toBe(0)
        ->and(collect(app(Schedule::class)->events())->contains(fn ($event) => str_contains((string) $event->command, 'agent-runs:close-idle')))->toBeTrue();
});

it('lets an Administrator see every Run and an Agent only its own', function (): void {
    $mine = Agents::openRun(Agents::create());
    $theirs = Agents::openRun($other = Agents::create('other-bot'));

    Agents::api($mine->agent, 'agent:read')->get('/api/v1/agent-runs')->assertOk()->assertJsonCount(1, 'data');
    Agents::api($mine->agent, 'agent:read')->get("/api/v1/agent-runs/{$theirs->id}")->assertNotFound();
    Api::as(Principal::factory()->admin()->create())->get('/api/v1/agent-runs')->assertOk()->assertJsonCount(2, 'data');
    Api::as(Principal::factory()->create())->get('/api/v1/agent-runs')->assertForbidden();
    Api::as(Principal::factory()->admin()->create())->idempotent('x')->post('/api/v1/agent-runs', ['model' => 'm', 'purpose' => 'p'])->assertForbidden();
});

it('refuses a write to another Incident in a Run opened for one, and accepts its sub-incidents', function (): void {
    [$agent, $incident, $uri] = writingAgent();
    $other = Incidents::create();
    Incidents::grant($agent, $other, Role::Investigator);
    $run = Agents::openRun($agent);
    $run->forceFill(['incident_id' => $incident->id])->save();
    $child = Incidents::create('Child', $incident);

    Agents::api($agent)->inRun($run->id)->idempotent('elsewhere')->post("/api/v1/incidents/{$other->reference}/sub-incidents", ['title' => 'Sub'])
        ->assertConflict()->assertJsonPath('code', 'run.other_incident');
    Agents::api($agent)->inRun($run->id)->idempotent('here')->post($uri, ['title' => 'Sub'])->assertCreated();
    Agents::api($agent)->inRun($run->id)->idempotent('below')->post("/api/v1/incidents/{$child->reference}/sub-incidents", ['title' => 'Grandchild'])->assertCreated();
});

it('gives an Agent no Capability of a Role it may not hold, however the Role Grant came about', function (): void {
    $incident = Incidents::create();
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Reviewer);

    expect(Standing::of($agent)->can(Capability::AssertionReview, $incident))->toBeFalse()
        ->and(Standing::of($agent)->roles($incident))->toBe([]);
});
