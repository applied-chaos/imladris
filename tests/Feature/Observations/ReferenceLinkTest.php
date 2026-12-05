<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const LINKS = '/api/incidents/INC-0001/reference-links';

/** @return array{0: ObservationScene, 1: string} a scene with a Threat Actor, EV-001, an Intrusion Set and an Attack Pattern in Reference Data */
function actorScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    return [$s, $s->record('threat_actor', ['name' => 'HERON-7'])];
}

it('links a Threat Actor to an Intrusion Set and an Attack Pattern with Confidence and Citations', function (): void {
    [$s, $ta] = actorScene();

    $s->analyst->post(LINKS, ['type' => 'attributed-to', 'source' => $ta, 'reference' => 'REF-IS-01', 'confidence' => 40, 'description' => 'infra overlap', 'citations' => [['evidence' => 'EV-001', 'locator' => 'p3']]])
        ->assertCreated()->assertJsonPath('code', 'LK-001')->assertJsonPath('type', 'attributed-to')
        ->assertJsonPath('source', $ta)->assertJsonPath('source_name', 'HERON-7')->assertJsonPath('source_type', 'observation')
        ->assertJsonPath('reference.name', 'Grey Heron')->assertJsonPath('confidence_label', 'med')
        ->assertJsonPath('review_state', 'accepted')->assertJsonPath('citations.0.locator', 'p3');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566'])
        ->assertCreated()->assertJsonPath('code', 'LK-002')->assertJsonPath('reference.external_id', 'T1566')->assertJsonPath('citations', []);

    expect(Json::column($s->get('reference-links')->assertOk(), 'code'))->toBe(['LK-001', 'LK-002'])
        ->and(Json::column($s->get("reference-links?source={$ta}"), 'code'))->toBe(['LK-001', 'LK-002'])
        ->and(Json::column($s->get('reference-links?reference=T1566'), 'code'))->toBe(['LK-002']);
});

it('starts an Agent link proposed', function (): void {
    [$s, $ta] = actorScene();

    $s->agent->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566'])->assertCreated()->assertJsonPath('review_state', 'proposed');
});

it('refuses pairs the kinds do not allow, unknown records and repeats', function (): void {
    [$s, $ta] = actorScene();
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post(LINKS, ['type' => 'attributed-to', 'source' => $ta, 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $host, 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => 'HO-099', 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T9999'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(LINKS, ['type' => 'owns', 'source' => $ta, 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('type');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566', 'citations' => [['evidence' => 'EV-050']]])->assertUnprocessable();
    expect(DB::table('reference_links')->count())->toBe(0);

    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566'])->assertCreated();
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'REF-AP-0001'])->assertConflict();
});

it('cites, uncites and withdraws a link by version', function (): void {
    [$s, $ta] = actorScene();
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566'])->assertCreated();

    $id = Json::string($s->analyst->post(LINKS.'/LK-001/citations', ['evidence' => 'EV-001'])->assertCreated(), 'id');
    $s->get('reference-links')->assertJsonCount(1, '0.citations');
    $s->analyst->delete(LINKS."/LK-001/citations/{$id}?version=1")->assertNoContent();

    $s->analyst->delete(LINKS.'/LK-001')->assertUnprocessable();
    $s->analyst->delete(LINKS.'/LK-001?version=5')->assertConflict()->assertJsonPath('current.code', 'LK-001');
    $s->analyst->delete(LINKS.'/LK-001?version=1')->assertNoContent();
    $s->get('reference-links')->assertJsonCount(0);
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566'])->assertCreated()->assertJsonPath('code', 'LK-002');
});

it('keeps links to people who can write and members who can read', function (): void {
    [$s, $ta] = actorScene();
    $body = ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566'];

    $s->viewer->post(LINKS, $body)->assertForbidden();
    $s->outsider->post(LINKS, $body)->assertNotFound();
    $s->analyst->post(LINKS, $body)->assertCreated();
    $s->viewer->get(LINKS)->assertOk()->assertJsonCount(1);
    $s->outsider->get(LINKS)->assertNotFound();
});

it('filters links by an Event or Finding source as well as an Observation', function (): void {
    [$s] = actorScene();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Phishing in', 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => 'FD-001', 'reference' => 'T1566'])->assertCreated();

    expect(Json::column($s->get('reference-links?source=FD-001'), 'code'))->toBe(['LK-001']);
    $s->get('reference-links?source=FD-009')->assertUnprocessable()->assertJsonValidationErrors('source');
});

it('links a Threat Actor, Event or Finding to a Vulnerability with targets', function (): void {
    [$s, $ta] = actorScene();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'SMBGhost', 'external_id' => 'CVE-2020-0796'])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'SMB exploited', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    $s->analyst->post(LINKS, ['type' => 'targets', 'source' => $ta, 'reference' => 'CVE-2020-0796', 'citations' => [['evidence' => 'EV-001']]])
        ->assertCreated()->assertJsonPath('type', 'targets')->assertJsonPath('reference.external_id', 'CVE-2020-0796');
    $s->analyst->post(LINKS, ['type' => 'targets', 'source' => 'FD-001', 'reference' => 'CVE-2020-0796'])
        ->assertCreated()->assertJsonPath('source_type', 'finding');
    $s->analyst->post(LINKS, ['type' => 'targets', 'source' => TimelineScene::event($s, ['description' => 'Exploit', 'time' => '2026-11-28T02:00:00Z']), 'reference' => 'CVE-2020-0796'])
        ->assertCreated()->assertJsonPath('source_type', 'event');
    $s->analyst->post(LINKS, ['type' => 'attributed-to', 'source' => 'FD-001', 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(LINKS, ['type' => 'targets', 'source' => $ta, 'reference' => 'CVE-2020-0796'])->assertConflict();
    $s->analyst->post(LINKS, ['type' => 'targets', 'source' => $ta, 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(LINKS, ['type' => 'uses', 'source' => $ta, 'reference' => 'CVE-2020-0796'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(LINKS, ['type' => 'targets', 'source' => $s->record('host', ['name' => 'fs-01']), 'reference' => 'CVE-2020-0796'])->assertUnprocessable()->assertJsonValidationErrors('source');
});
