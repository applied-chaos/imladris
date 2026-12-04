<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Models\PrincipalKind;
use Tests\Support\Api;

/** @param array<string, mixed> $attributes */
function person(string $username, array $attributes = []): Principal
{
    return Principal::factory()->create(['username' => $username, ...$attributes]);
}

/** @param list<array{username: string, role: string}> $members */
function incidentWith(Api $lead, array $members): void
{
    $lead->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => $members])->assertCreated();
}

function roleScene(): Api
{
    $lead = Api::as(person('lead'));
    person('viewer');
    person('analyst');
    person('outsider');
    incidentWith($lead, [['username' => 'viewer', 'role' => 'viewer'], ['username' => 'analyst', 'role' => 'analyst']]);

    return $lead;
}

it('hides an Incident from non-members, Admins and Agents', function (string $username, bool $admin, PrincipalKind $kind): void {
    roleScene();
    $api = Api::as(Principal::query()->where('username', $username)->first() ?? person($username, ['is_admin' => $admin, 'kind' => $kind]));

    $api->get('/api/incidents/INC-0001')->assertNotFound();
    $api->get('/api/incidents/INC-0001/members')->assertNotFound();
    $api->get('/api/incidents/INC-0001/audit')->assertNotFound();
    expect($api->get('/api/incidents')->json())->toBe([]);
})->with([
    'non-member' => ['outsider', false, PrincipalKind::Human],
    'admin' => ['root', true, PrincipalKind::Human],
    'agent' => ['bot', false, PrincipalKind::Agent],
]);

it('lets every role read but only a Lead change an Incident and its membership', function (string $username, int $edit): void {
    roleScene();
    $api = Api::as(Principal::query()->where('username', $username)->firstOrFail());

    $api->get('/api/incidents/INC-0001')->assertOk();
    $api->get('/api/incidents/INC-0001/members')->assertOk();
    $api->get('/api/incidents/INC-0001/audit')->assertOk();
    $api->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'x'])->assertStatus($edit);
    $api->post('/api/incidents/INC-0001/members', ['username' => 'outsider', 'role' => 'viewer'])->assertStatus($edit === 200 ? 201 : $edit);
    $api->patch('/api/incidents/INC-0001/members/viewer', ['version' => 1, 'role' => 'analyst'])->assertStatus($edit);
    $api->delete('/api/incidents/INC-0001/members/analyst?version=1')->assertStatus($edit === 200 ? 204 : $edit);
})->with([
    'viewer' => ['viewer', 403],
    'analyst' => ['analyst', 403],
    'lead' => ['lead', 200],
]);

it('lets only humans open Incidents', function (): void {
    $agent = Api::as(person('bot', ['kind' => PrincipalKind::Agent]));

    $agent->post('/api/incidents', ['title' => 'Mine'])->assertForbidden();
});
