<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const STALE_BASE = '/api/incidents/INC-0001';

it('answers a stale Verdict withdrawal with the current Verdict', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    $s->analyst->post(STALE_BASE."/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $s->analyst->delete(STALE_BASE.'/verdicts/VD-001?version=9')
        ->assertConflict()->assertJsonPath('current.code', 'VD-001')->assertJsonStructure(['message', 'current' => ['verdict', 'version']]);
});

it('answers a stale Event edit and a stale Citation withdrawal with the current records', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $event = TimelineScene::event($s);
    $s->analyst->patch(STALE_BASE."/events/{$event}", ['version' => 9, 'description' => 'Changed'])
        ->assertConflict()->assertJsonPath('current.code', $event)->assertJsonStructure(['message', 'current' => ['description']]);

    $id = $s->analyst->post(STALE_BASE."/events/{$event}/citations", ['evidence' => 'EV-001'])->assertCreated()->json('id');
    assert(is_string($id));
    $s->analyst->delete(STALE_BASE."/events/{$event}/citations/{$id}?version=9")
        ->assertConflict()->assertJsonPath('current.id', $id)->assertJsonPath('current.evidence', 'EV-001');
});

it('answers a stale Observation Citation withdrawal with the current Citation', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    $id = $s->analyst->post(STALE_BASE."/observations/{$ip}/citations", ['evidence' => 'EV-001'])->assertCreated()->json('id');
    assert(is_string($id));

    $s->analyst->delete(STALE_BASE."/observations/{$ip}/citations/{$id}?version=9")
        ->assertConflict()->assertJsonPath('current.id', $id);
});

it('answers a stale Finding edit and Finding Citation withdrawal with the current records', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post(STALE_BASE.'/findings', ['statement' => 'Phishing in', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    $s->analyst->patch(STALE_BASE.'/findings/FD-001', ['version' => 9, 'statement' => 'Other'])
        ->assertConflict()->assertJsonPath('current.code', 'FD-001');
    $id = $s->analyst->get(STALE_BASE.'/findings/FD-001')->json('citations.0.id');
    assert(is_string($id));
    $s->analyst->delete(STALE_BASE."/findings/FD-001/citations/{$id}?version=9")
        ->assertConflict()->assertJsonPath('current.id', $id);
});

it('answers a stale Clock Skew removal with the current skew', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $host = $s->record('host', ['name' => 'fs-01']);
    TimelineScene::skew($s, $host, 60)->assertSuccessful();

    $s->analyst->delete(STALE_BASE."/hosts/{$host}/clock-skew?version=9")
        ->assertConflict()->assertJsonPath('current.offset_seconds', 60);
});

it('rejects a removal without a version before touching the record', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s);

    $s->analyst->delete(STALE_BASE."/events/{$event}")->assertUnprocessable()->assertJsonValidationErrors('version');
});

it('does not log an expected 409 as an error', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $log = Log::spy();

    $s->analyst->patch(STALE_BASE."/observations/{$host}", ['version' => 9, 'name' => 'fs-02'])->assertConflict();

    $log->shouldNotHaveReceived('error');
    $log->shouldNotHaveReceived('log');
});
