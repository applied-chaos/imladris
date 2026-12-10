<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Incidents\RoleGrant;
use App\Models\Principal;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;

it('refuses to grant Reviewer to an Agent, even for an Administrator', function (): void {
    $incident = Incidents::create();
    $agent = Agents::create('triage-bot');
    $admin = Principal::factory()->admin()->create();

    Api::as($admin)->post("/api/v1/incidents/{$incident->reference}/grants", ['principal' => 'triage-bot', 'role' => 'reviewer'])
        ->assertUnprocessable()->assertJsonValidationErrors(['principal']);

    expect(RoleGrant::query()->where('principal_id', $agent->id)->count())->toBe(0);
});

it('grants an Agent the Agent Role', function (): void {
    $incident = Incidents::create();
    Agents::create('triage-bot');

    Api::as(Principal::factory()->admin()->create())->post("/api/v1/incidents/{$incident->reference}/grants", ['principal' => 'triage-bot', 'role' => Role::Agent->value])->assertCreated();
});
