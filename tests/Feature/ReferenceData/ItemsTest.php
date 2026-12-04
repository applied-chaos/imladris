<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\ReferenceScene;

it('lets Leads and Admins add items with gap-free codes per kind', function (): void {
    $s = ReferenceScene::make();

    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron', 'attributes' => ['aliases' => ['HERON-7'], 'motivation' => 'Financial']])
        ->assertCreated()->assertJsonPath('code', 'REF-IS-01')->assertJsonPath('version', 1)->assertJsonPath('attributes.aliases.0', 'HERON-7');
    $s->admin->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Quiet Ferry'])->assertCreated()->assertJsonPath('code', 'REF-IS-02');
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Password Spraying', 'external_id' => 'T1110.003', 'attributes' => ['tactics' => ['credential-access']]])
        ->assertCreated()->assertJsonPath('code', 'REF-AP-0001');
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'ignored', 'external_id' => 'cve-2020-0796'])
        ->assertCreated()->assertJsonPath('code', 'REF-VU-0001')->assertJsonPath('name', 'CVE-2020-0796')->assertJsonPath('external_id', 'CVE-2020-0796');
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'Unknown Crew'])->assertCreated()->assertJsonPath('code', 'REF-TA-01');
});

it('refuses direct changes from Analysts, Viewers, outsiders', function (): void {
    $s = ReferenceScene::make();
    foreach ([$s->analyst, $s->viewer, $s->outsider] as $who) {
        $who->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'X'])->assertForbidden();
    }
    expect(DB::table('reference_items')->count())->toBe(0);
});

it('rejects duplicates, bad ids and attributes that do not fit the kind', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'Unknown Crew'])->assertCreated();

    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'unknown crew'])->assertConflict();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'x', 'external_id' => 'nope'])->assertUnprocessable();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'x', 'external_id' => 'CVE-1'])->assertUnprocessable();
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'x', 'external_id' => 'T1000'])->assertUnprocessable();
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'y', 'attributes' => ['tactics' => ['x']]])->assertUnprocessable();
    $s->lead->post('/api/reference-data', ['kind' => 'bogus', 'name' => 'y'])->assertUnprocessable();
});

it('lists one kind with search, capabilities, counts and total', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron', 'attributes' => ['aliases' => ['HERON-7']]]);
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Quiet Ferry']);
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'Unknown Crew']);

    $s->analyst->get('/api/reference-data?kind=intrusion_set')->assertOk()
        ->assertJsonPath('can_edit', false)->assertJsonPath('can_propose', true)
        ->assertJsonPath('total', 2)->assertJsonPath('counts.threat_actor', 1)->assertJsonPath('counts.intrusion_set', 2)
        ->assertJsonPath('items.0.name', 'Grey Heron')->assertJsonPath('last_sync', null);
    $s->lead->get('/api/reference-data?kind=intrusion_set&q=heron-7')->assertJsonPath('total', 1)->assertJsonPath('can_edit', true)->assertJsonPath('can_propose', false);
    $s->outsider->get('/api/reference-data')->assertOk()->assertJsonPath('can_edit', false)->assertJsonPath('can_propose', false);
    $s->viewer->get('/api/reference-data?kind=bogus')->assertUnprocessable();
});

it('shows an item by code, ATT&CK id or CVE id and 404s unknown ones', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Password Spraying', 'external_id' => 'T1110.003']);
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'x', 'external_id' => 'CVE-2020-0796']);

    $s->viewer->get('/api/reference-data/REF-AP-0001')->assertOk()->assertJsonPath('name', 'Password Spraying');
    $s->viewer->get('/api/reference-data/T1110.003')->assertOk()->assertJsonPath('code', 'REF-AP-0001');
    $s->viewer->get('/api/reference-data/cve-2020-0796')->assertOk()->assertJsonPath('code', 'REF-VU-0001');
    $s->viewer->get('/api/reference-data/REF-AP-0002')->assertNotFound();
});

it('changes an item only against its current version and keeps history in the audit log', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron', 'attributes' => ['aliases' => ['A'], 'motivation' => 'Financial']]);

    $s->lead->patch('/api/reference-data/REF-IS-01', ['version' => 1, 'description' => 'Banks', 'attributes' => ['aliases' => ['A', 'B']]])
        ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('attributes.aliases.1', 'B')->assertJsonPath('attributes.motivation', 'Financial');
    $s->admin->patch('/api/reference-data/REF-IS-01', ['version' => 1, 'description' => 'Stale'])
        ->assertConflict()->assertJsonPath('current.description', 'Banks')->assertJsonPath('current.version', 2);
    $s->lead->patch('/api/reference-data/REF-IS-01', ['description' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('version');
    $s->analyst->patch('/api/reference-data/REF-IS-01', ['version' => 2, 'description' => 'x'])->assertForbidden();
    $s->lead->patch('/api/reference-data/REF-IS-01', ['version' => 2, 'attributes' => ['tactics' => ['x']]])->assertUnprocessable();
    $s->lead->patch('/api/reference-data/REF-IS-01', ['version' => 2, 'name' => 'Quiet Ferry'])->assertOk()->assertJsonPath('name', 'Quiet Ferry');
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Other']);
    $s->lead->patch('/api/reference-data/REF-IS-01', ['version' => 3, 'name' => 'other'])->assertConflict();

    expect(DB::table('audit_log')->where('entity_type', 'reference_items')->whereNull('incident_id')->count())->toBe(4);
});

it('refuses to rename a Vulnerability away from its CVE id', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'x', 'external_id' => 'CVE-2020-0796']);
    $s->lead->patch('/api/reference-data/CVE-2020-0796', ['version' => 1, 'name' => 'Zerologon'])->assertUnprocessable();
});
