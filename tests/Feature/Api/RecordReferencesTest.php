<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;

it('shows and closes an Agent Run by reference, and takes it in the Agent-Run header', function (): void {
    $agent = Agents::create();
    $incident = Incidents::create();
    Incidents::grant($agent, $incident, Role::Investigator);
    $run = Agents::openRun($agent);

    $shown = Agents::api($agent)->get("/api/v1/agent-runs/{$run->id}")->assertOk();
    expect($shown->json('reference'))->toStartWith('RUN-');
    $reference = Json::string($shown, 'reference');

    Agents::api($agent)->get("/api/v1/agent-runs/{$reference}")->assertOk()->assertJsonPath('id', $run->id);
    Agents::api($agent)->get('/api/v1/agent-runs/GRT-1')->assertNotFound();
    Agents::api($agent)->inRun($run->id)->idempotent('sub')->post("/api/v1/incidents/{$incident->reference}/sub-incidents", ['title' => 'Child'])->assertCreated();
    Agents::api($agent)->inRun($reference)->idempotent('sub2')->post("/api/v1/incidents/{$incident->reference}/sub-incidents", ['title' => 'Child 2'])->assertCreated();
    Agents::api($agent)->idempotent('close')->post("/api/v1/agent-runs/{$reference}/close")->assertOk();
});

it('names a Role Grant by reference and revokes it by that reference', function (): void {
    $incident = Incidents::create();
    $admin = Principal::factory()->admin()->create(['username' => 'root']);
    Principal::factory()->create(['username' => 'sam']);
    $uri = "/api/v1/incidents/{$incident->reference}/grants";

    $granted = Api::as($admin)->post($uri, ['principal' => 'sam', 'role' => 'investigator'])->assertCreated();
    expect($granted->json('reference'))->toStartWith('GRT-');
    $reference = Json::string($granted, 'reference');

    Api::as($admin)->delete("{$uri}/{$reference}?version=1")->assertNoContent();
});

it('numbers allowlist entries, and finds one by reference', function (): void {
    $admin = Api::asAdmin();
    $created = $admin->post('/api/v1/settings/allowlist', ['kind' => 'username', 'value' => 'alice'])->assertCreated();
    $reference = Json::string($created, 'reference');

    expect($reference)->toStartWith('ALW-');
    $admin->delete("/api/v1/settings/allowlist/{$reference}?version=1")->assertNoContent();
});
