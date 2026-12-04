<?php

declare(strict_types=1);

use App\Models\Principal;
use Tests\Support\Api;

/** @return array{lead: Api, other: Api, admin: Api} */
function conflictScene(): array
{
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    $other = Api::as(Principal::factory()->create(['username' => 'other']));
    $admin = Api::as(Principal::factory()->admin()->create(['username' => 'root']));
    $lead->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [['username' => 'other', 'role' => 'lead']]])->assertCreated();

    return ['lead' => $lead, 'other' => $other, 'admin' => $admin];
}

it('answers a stale Incident save with 409 and the current record, changing nothing', function (): void {
    ['lead' => $lead, 'other' => $other, 'admin' => $admin] = conflictScene();
    $lead->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'First'])->assertOk()->assertJson(['version' => 2]);

    $other->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'Second'])
        ->assertConflict()
        ->assertJsonPath('current.title', 'First')
        ->assertJsonPath('current.version', 2);
    $lead->get('/api/incidents/INC-0001')->assertJsonPath('title', 'First');
});

it('answers stale member saves and removals with 409 and the current member', function (): void {
    ['lead' => $lead, 'other' => $other, 'admin' => $admin] = conflictScene();
    $lead->patch('/api/incidents/INC-0001/members/other', ['version' => 1, 'role' => 'analyst'])->assertOk();

    $lead->patch('/api/incidents/INC-0001/members/other', ['version' => 1, 'role' => 'viewer'])
        ->assertConflict()->assertJsonPath('current.role', 'analyst')->assertJsonPath('current.version', 2);
    $lead->delete('/api/incidents/INC-0001/members/other?version=1')
        ->assertConflict()->assertJsonPath('current.username', 'other');
});

it('answers stale settings saves with 409', function (): void {
    ['lead' => $lead, 'other' => $other, 'admin' => $admin] = conflictScene();
    $admin->patch('/api/settings', ['version' => 1, 'default_tlp' => 'GREEN'])->assertOk();

    $admin->patch('/api/settings', ['version' => 1, 'default_tlp' => 'RED'])
        ->assertConflict()->assertJsonPath('current.default_tlp', 'GREEN');
});

it('requires the version on every save', function (): void {
    ['lead' => $lead, 'other' => $other, 'admin' => $admin] = conflictScene();
    $lead->patch('/api/incidents/INC-0001', ['title' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('version');
    $lead->patch('/api/incidents/INC-0001/members/other', ['role' => 'viewer'])->assertUnprocessable();
    $lead->delete('/api/incidents/INC-0001/members/other')->assertUnprocessable();
    $admin->patch('/api/settings', ['default_tlp' => 'RED'])->assertUnprocessable();
});
