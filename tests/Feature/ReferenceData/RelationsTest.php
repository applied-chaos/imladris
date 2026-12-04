<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\ReferenceScene;

function relationScene(): ReferenceScene
{
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'Unknown Crew'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Password Spraying', 'external_id' => 'T1110.003'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'x', 'external_id' => 'CVE-2020-0796'])->assertCreated();

    return $s;
}

it('relates an Intrusion Set to the Attack Patterns it uses and shows both directions', function (): void {
    $s = relationScene();

    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'T1110.003'])
        ->assertCreated()->assertJsonPath('uses.0.code', 'REF-AP-0001')->assertJsonPath('attack_patterns', 1);
    $s->viewer->get('/api/reference-data/T1110.003')->assertJsonPath('used_by.0.name', 'Grey Heron');
    $s->lead->post('/api/reference-data/REF-TA-01/relations', ['type' => 'attributed-to', 'target' => 'REF-IS-01'])
        ->assertCreated()->assertJsonPath('attributed_to.0.name', 'Grey Heron');
    $s->viewer->get('/api/reference-data?kind=intrusion_set')->assertJsonPath('items.0.attack_patterns', 1);
});

it('adds the same relation once', function (): void {
    $s = relationScene();
    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'T1110.003'])->assertCreated();
    $s->admin->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'REF-AP-0001'])->assertCreated();

    expect(DB::table('reference_relations')->count())->toBe(1);
});

it('refuses relations between the wrong kinds, unknown targets and non-editors', function (): void {
    $s = relationScene();

    $s->lead->post('/api/reference-data/REF-AP-0001/relations', ['type' => 'uses', 'target' => 'T1110.003'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'attributed-to', 'target' => 'REF-IS-01'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'CVE-2020-0796'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'T9999'])->assertNotFound();
    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'bogus', 'target' => 'T1110.003'])->assertUnprocessable();
    $s->analyst->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'T1110.003'])->assertForbidden();
});

it('records who changed what in an item history', function (): void {
    $s = relationScene();
    $s->lead->patch('/api/reference-data/REF-IS-01', ['version' => 1, 'description' => 'Banks'])->assertOk();

    $s->viewer->get('/api/reference-data/REF-IS-01')
        ->assertJsonPath('history.0.text', 'changed description')->assertJsonPath('history.0.by', 'lead')
        ->assertJsonPath('history.1.text', 'created REF-IS-01');
});
