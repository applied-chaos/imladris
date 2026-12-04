<?php

declare(strict_types=1);

use App\Incidents\IncidentMember;
use App\Models\Principal;
use Tests\Support\Api;

/** @return array{lead: Api} */
function memberScene(): array
{
    $lead = Api::as(Principal::factory()->create(['username' => 'lead', 'display_name' => 'Lee Lead']));
    Principal::factory()->create(['username' => 'ann']);
    $lead->post('/api/incidents', ['title' => 'Finance intrusion'])->assertCreated();

    return ['lead' => $lead];
}

it('lists, adds, changes and removes members, keeping removals as tombstones', function (): void {
    ['lead' => $lead] = memberScene();
    $added = $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'viewer'])->assertCreated();
    expect(array_column(Api::rows($added), 'role', 'username'))->toBe(['lead' => 'lead', 'ann' => 'viewer'])
        ->and(Api::rows($added)[1])->toMatchArray(['added_by' => 'lead', 'version' => 1]);

    $changed = $lead->patch('/api/incidents/INC-0001/members/ann', ['version' => 1, 'role' => 'analyst'])->assertOk();
    expect($changed->json('1.role'))->toBe('analyst')->and($changed->json('1.version'))->toBe(2);

    $lead->delete('/api/incidents/INC-0001/members/ann?version=2')->assertNoContent();
    expect(array_column(Api::rows($lead->get('/api/incidents/INC-0001/members')), 'username'))->toBe(['lead'])
        ->and(IncidentMember::withTrashed()->whereNotNull('deleted_at')->count())->toBe(1);

    $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'viewer'])->assertCreated();
});

it('rejects duplicates, unknown people and a missing last Lead', function (): void {
    ['lead' => $lead] = memberScene();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'lead', 'role' => 'viewer'])->assertConflict();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'nobody', 'role' => 'viewer'])->assertUnprocessable();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'boss'])->assertUnprocessable();

    $lead->patch('/api/incidents/INC-0001/members/lead', ['version' => 1, 'role' => 'analyst'])
        ->assertConflict()->assertJsonPath('message', 'Last Lead. Make another member Lead first.');
    $lead->delete('/api/incidents/INC-0001/members/lead?version=1')->assertConflict();
});

it('records a member marking override and lets it be cleared', function (): void {
    ['lead' => $lead] = memberScene();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'viewer']);

    $set = $lead->patch('/api/incidents/INC-0001/members/ann', ['version' => 1, 'tlp' => 'RED', 'pap' => 'GREEN']);
    expect($set->json('1.tlp'))->toBe('RED')->and($set->json('1.pap'))->toBe('GREEN');

    $cleared = $lead->patch('/api/incidents/INC-0001/members/ann', ['version' => 2, 'tlp' => null]);
    expect($cleared->json('1.tlp'))->toBeNull()->and($cleared->json('1.pap'))->toBe('GREEN');
});

it('refuses to hard-delete a record', function (): void {
    ['lead' => $lead] = memberScene();
    IncidentMember::query()->firstOrFail()->delete();
})->throws(LogicException::class);
