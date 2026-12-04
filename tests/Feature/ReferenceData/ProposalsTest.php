<?php

declare(strict_types=1);

use App\ReferenceData\NewReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ReferenceScene;

function proposedIntrusionSet(ReferenceScene $s): string
{
    $id = $s->analyst->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'intrusion_set', 'name' => 'Quiet Ferry', 'attributes' => ['aliases' => ['QF']]]])
        ->assertCreated()->assertJsonPath('state', 'proposed')->assertJsonPath('proposed_by', 'analyst')->assertJsonPath('reference', null)->json('id');
    assert(is_string($id));

    return $id;
}

it('holds an Analyst proposal until a Lead accepts it, then adds the item', function (): void {
    $s = ReferenceScene::make();
    $id = proposedIntrusionSet($s);
    expect(DB::table('reference_items')->count())->toBe(0);

    $s->lead->post("/api/reference-data/proposals/{$id}/accept")->assertOk()
        ->assertJsonPath('state', 'accepted')->assertJsonPath('reviewed_by', 'lead')->assertJsonPath('reference', 'REF-IS-01')->assertJsonPath('proposed_by', 'analyst');
    $s->viewer->get('/api/reference-data/REF-IS-01')->assertOk()->assertJsonPath('attributes.aliases.0', 'QF');
});

it('applies an edit proposal to the item at accept time', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron', 'attributes' => ['motivation' => 'Financial']]);
    $id = $s->analyst->post('/api/reference-data/proposals', ['action' => 'edit', 'reference' => 'REF-IS-01', 'edit' => ['description' => 'Banks', 'attributes' => ['aliases' => ['H7']]]])
        ->assertCreated()->assertJsonPath('reference', 'REF-IS-01')->assertJsonPath('name', 'Grey Heron')->json('id');
    assert(is_string($id));
    $s->lead->patch('/api/reference-data/REF-IS-01', ['version' => 1, 'description' => 'Other'])->assertOk();

    $s->admin->post("/api/reference-data/proposals/{$id}/accept")->assertOk();
    $s->viewer->get('/api/reference-data/REF-IS-01')->assertJsonPath('description', 'Banks')->assertJsonPath('attributes.motivation', 'Financial')->assertJsonPath('attributes.aliases.0', 'H7')->assertJsonPath('version', 3);
});

it('rejects with a reason and keeps the item out', function (): void {
    $s = ReferenceScene::make();
    $id = proposedIntrusionSet($s);

    $s->lead->post("/api/reference-data/proposals/{$id}/reject")->assertUnprocessable()->assertJsonValidationErrors('reason');
    $s->lead->post("/api/reference-data/proposals/{$id}/reject", ['reason' => 'Duplicate of Grey Heron'])->assertOk()
        ->assertJsonPath('state', 'rejected')->assertJsonPath('reason', 'Duplicate of Grey Heron');
    expect(DB::table('reference_items')->count())->toBe(0);
});

it('answers a second review with 409 and the proposal as it stands', function (): void {
    $s = ReferenceScene::make();
    $id = proposedIntrusionSet($s);
    $s->lead->post("/api/reference-data/proposals/{$id}/accept")->assertOk();

    $s->admin->post("/api/reference-data/proposals/{$id}/reject", ['reason' => 'x'])->assertConflict()->assertJsonPath('current.state', 'accepted');
    $s->admin->post("/api/reference-data/proposals/{$id}/accept")->assertConflict();
    expect(DB::table('reference_items')->count())->toBe(1);
});

it('does not accept a proposal that clashes with an item added meanwhile', function (): void {
    $s = ReferenceScene::make();
    $id = proposedIntrusionSet($s);
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'quiet ferry'])->assertCreated();

    $s->lead->post("/api/reference-data/proposals/{$id}/accept")->assertConflict();
    $s->lead->get('/api/reference-data/proposals?state=proposed')->assertJsonPath('0.id', $id);
});

it('lets only Analysts propose and validates the proposal when it is made', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'threat_actor', 'name' => 'X']])->assertConflict();
    $s->admin->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'threat_actor', 'name' => 'X']])->assertConflict();
    $s->viewer->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'threat_actor', 'name' => 'X']])->assertForbidden();
    $s->outsider->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'threat_actor', 'name' => 'X']])->assertForbidden();
    $s->analyst->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'attack_pattern', 'name' => 'X', 'external_id' => 'bad']])->assertUnprocessable()->assertJsonValidationErrors('create.external_id');
    $s->analyst->post('/api/reference-data/proposals', ['action' => 'create', 'edit' => ['name' => 'X']])->assertUnprocessable();
    $s->analyst->post('/api/reference-data/proposals', ['action' => 'edit', 'reference' => 'REF-IS-09', 'edit' => ['name' => 'X']])->assertNotFound();
    $s->analyst->post('/api/reference-data/proposals', ['action' => 'edit', 'reference' => 'REF-IS-01', 'edit' => []])->assertUnprocessable();
    expect(DB::table('reference_proposals')->count())->toBe(0);
});

it('shows Leads and Admins every proposal and everyone else only their own', function (): void {
    $s = ReferenceScene::make();
    proposedIntrusionSet($s);

    $s->lead->get('/api/reference-data/proposals')->assertJsonCount(1);
    $s->admin->get('/api/reference-data/proposals')->assertJsonCount(1);
    $s->analyst->get('/api/reference-data/proposals')->assertJsonCount(1);
    $s->viewer->get('/api/reference-data/proposals')->assertJsonCount(0);
    $s->lead->get('/api/reference-data/proposals?state=accepted')->assertJsonCount(0);
    $s->lead->get('/api/reference-data/proposals?state=bogus')->assertUnprocessable();
    $s->analyst->post('/api/reference-data/proposals/'.fake()->uuid().'/accept')->assertForbidden();
    $s->lead->post('/api/reference-data/proposals/'.fake()->uuid().'/accept')->assertNotFound();
});

it('answers a create without a kind with a validation error, not a crash', function (): void {
    $s = ReferenceScene::make();
    $s->analyst->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['name' => 'No Kind']])->assertUnprocessable()->assertJsonValidationErrors(['create.kind']);

    expect(fn (): NewReference => NewReference::parse(['name' => 'No Kind'], 'create.'))->toThrow(ValidationException::class);
});
