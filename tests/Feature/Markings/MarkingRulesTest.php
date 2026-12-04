<?php

declare(strict_types=1);

use App\Records\AuditEntry;
use Tests\Support\Api;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const MARKED = '/api/incidents/INC-0001/records/HO-001/markings';

function markedActor(ObservationScene $s, string $as): Api
{
    return $as === 'agent' ? $s->agent : $s->analyst;
}

function markedScene(): ObservationScene
{
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);

    return $s;
}

it('shows the effective markings, the Incident default where a record has none', function (): void {
    $s = markedScene();

    $s->get('observations')->assertJsonPath('0.tlp', 'AMBER')->assertJsonPath('0.pap', 'AMBER');
});

it('lets an Analyst or Agent make a marking stricter and audits the change', function (string $as): void {
    $s = markedScene();

    markedActor($s, $as)->put(MARKED, ['version' => 1, 'tlp' => 'RED'])->assertOk()
        ->assertJsonPath('tlp', 'RED')->assertJsonPath('pap', 'AMBER')->assertJsonPath('version', 2);
    $s->get('observations')->assertJsonPath('0.tlp', 'RED');

    $entry = AuditEntry::query()->where('entity_type', 'observations')->where('action', 'updated')->firstOrFail();
    expect($entry->before)->toMatchArray(['tlp' => null])->and($entry->after)->toMatchArray(['tlp' => 'RED']);
})->with(['analyst', 'agent']);

it('refuses an Analyst or Agent loosening a marking', function (string $as): void {
    $s = markedScene();
    $s->lead->put(MARKED, ['version' => 1, 'tlp' => 'RED', 'pap' => 'RED'])->assertOk();

    markedActor($s, $as)->put(MARKED, ['version' => 2, 'tlp' => 'AMBER'])->assertForbidden();
    markedActor($s, $as)->put(MARKED, ['version' => 2, 'pap' => 'GREEN'])->assertForbidden();
    markedActor($s, $as)->put(MARKED, ['version' => 2, 'tlp' => 'GREEN', 'pap' => 'RED'])->assertForbidden();
    $s->get('observations')->assertJsonPath('0.tlp', 'RED')->assertJsonPath('0.version', 2);
})->with(['analyst', 'agent']);

it('refuses loosening below the Incident default even from an inherited marking', function (): void {
    $s = markedScene();

    $s->analyst->put(MARKED, ['version' => 1, 'tlp' => 'GREEN'])->assertForbidden();
});

it('lets a Lead loosen a marking', function (): void {
    $s = markedScene();

    $s->lead->put(MARKED, ['version' => 1, 'tlp' => 'CLEAR', 'pap' => 'GREEN'])->assertOk()
        ->assertJsonPath('tlp', 'CLEAR')->assertJsonPath('pap', 'GREEN');
});

it('answers 409 with the current markings for a stale version, 404 outside the Incident and 403 for a Viewer', function (): void {
    $s = markedScene();
    $s->lead->put(MARKED, ['version' => 1, 'tlp' => 'RED'])->assertOk();

    $s->analyst->put(MARKED, ['version' => 1, 'tlp' => 'RED'])->assertConflict()->assertJsonPath('current.tlp', 'RED');
    $s->viewer->put(MARKED, ['version' => 2, 'tlp' => 'RED'])->assertForbidden();
    $s->outsider->put(MARKED, ['version' => 2, 'tlp' => 'RED'])->assertNotFound();
    $s->lead->put('/api/incidents/INC-0001/records/HO-099/markings', ['version' => 1, 'tlp' => 'RED'])->assertNotFound();
    $s->lead->put(MARKED, ['version' => 2])->assertUnprocessable();
});

function markedRecords(): ObservationScene
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'dc-01']);
    ObservationScene::relate('HO-001', 'HO-002');
    $s->record('threat_actor', ['name' => 'Wizard Spider']);
    $base = '/api/incidents/INC-0001';
    $s->analyst->post("{$base}/observations/HO-001/verdicts", ['verdict' => 'malicious', 'confidence' => 80, 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->analyst->post("{$base}/findings", ['statement' => 'Seen', 'narrative' => 'n', 'citations' => [['target' => 'EV-001']]])->assertCreated();
    TimelineScene::event($s);
    TimelineScene::skew($s, 'HO-001', 30)->assertSuccessful();

    return $s;
}

it('exposes tlp and pap on every record type and lets them be set by code', function (string $code, string $list, string $at = ''): void {
    $s = markedRecords();
    $base = '/api/incidents/INC-0001';

    $s->viewer->get("{$base}/{$list}")->assertOk()->assertJsonPath($at.'0.tlp', 'AMBER')->assertJsonPath($at.'0.pap', 'AMBER');
    $s->analyst->put("{$base}/records/{$code}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk()->assertJsonPath('tlp', 'RED');
    $s->viewer->get("{$base}/{$list}")->assertOk()->assertJsonPath($at.'0.tlp', 'RED')->assertJsonPath($at.'0.pap', 'AMBER');
    $s->analyst->put("{$base}/records/{$code}/markings", ['version' => 2, 'tlp' => 'GREEN'])->assertForbidden();
})->with([
    'observation' => ['HO-001', 'observations'],
    'relationship' => ['RL-001', 'relationships'],
    'verdict' => ['VD-001', 'verdicts'],
    'finding' => ['FD-001', 'findings', 'items.'],
    'event' => ['EVT-001', 'timeline', 'events.'],
    'clock skew' => ['CS-001', 'clock-skews'],
    'evidence' => ['EV-001', 'evidence'],
]);
