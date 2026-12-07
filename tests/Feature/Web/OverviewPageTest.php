<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;
use Tests\Support\Web;

it('groups consecutive activity by the same author on the same kind of record', function (): void {
    $s = ObservationScene::make();
    foreach (['192.0.2.1', '192.0.2.2', '192.0.2.3'] as $ip) {
        $s->record('ip_address', ['address' => $ip]);
    }
    $s->record('ip_address', ['address' => '192.0.2.4'], $s->lead);

    Web::asNamed('viewer')->get('/incidents/INC-0001')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('overview.activity.0.code', 'IP-004')
        ->where('overview.activity.0.count', 1)
        ->where('overview.activity.1.author', 'analyst')
        ->where('overview.activity.1.entity_type', 'observations')
        ->where('overview.activity.1.action', 'created')
        ->where('overview.activity.1.code', 'IP-003')
        ->where('overview.activity.1.count', 3)
        ->where('overview.activity.1.records', 3));
});

it('counts repeated edits of one record as one record', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    foreach (['Linux', 'BSD'] as $version => $os) {
        $s->analyst->patch("/api/incidents/INC-0001/observations/{$host}", ['version' => $version + 1, 'os' => $os])->assertOk();
    }

    Web::asNamed('viewer')->get('/incidents/INC-0001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('overview.activity.0.action', 'updated')
        ->where('overview.activity.0.count', 2)
        ->where('overview.activity.0.records', 1));
});

it('tells the story: accepted Supported Findings by confidence, and the first and last Events', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Initial access via VPN', 'confidence' => 60, 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Data staged on fs-01', 'confidence' => 90, 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'No Citations yet', 'confidence' => 99])->assertCreated();
    $s->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Proposed by the Agent', 'confidence' => 95, 'citations' => [['target' => 'EV-001']]])->assertCreated();
    TimelineScene::event($s, ['title' => 'Exfiltration', 'time' => '2026-11-29T10:00:00Z']);
    TimelineScene::event($s, ['title' => 'First logon', 'time' => '2026-11-27T08:00:00Z']);
    TimelineScene::event($s, ['title' => 'Lateral movement', 'time' => '2026-11-28T09:00:00Z']);
    TimelineScene::event($s, ['title' => 'Agent guess', 'time' => '2026-11-30T09:00:00Z'], $s->agent);

    Web::asNamed('viewer')->get('/incidents/INC-0001')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('overview.key_findings', 2)
        ->where('overview.key_findings.0.code', 'FD-002')
        ->where('overview.key_findings.1.code', 'FD-001')
        ->where('overview.story.first.title', 'First logon')
        ->where('overview.story.last.title', 'Exfiltration')
        ->where('overview.story.last.code', 'EVT-001')
        ->where('overview.story.events', 3));
});

it('has no story Events while the Timeline is empty', function (): void {
    ObservationScene::make();

    Web::asNamed('viewer')->get('/incidents/INC-0001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('overview.key_findings', [])
        ->where('overview.story.first', null)
        ->where('overview.story.last', null)
        ->where('overview.story.events', 0));
});
