<?php

declare(strict_types=1);

use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

it('finds Events by code or description', function (): void {
    $s = ObservationScene::make();
    $code = TimelineScene::event($s, ['description' => 'Spray against the VPN']);

    $hits = Json::rows($s->viewer->get(TimelineScene::BASE.'/search?q=vpn'), 'hits');
    expect($hits)->toHaveCount(1)->and($hits[0]['kind'])->toBe('event')->and($hits[0]['code'])->toBe($code)
        ->and($hits[0]['title'])->toBe('Spray against the VPN')->and($hits[0]['path'])->toBe("/incidents/INC-0001/events/{$code}");
    expect(Json::rows($s->viewer->get(TimelineScene::BASE.'/search?q=evt-001'), 'hits'))->toHaveCount(1);
    $s->outsider->get(TimelineScene::BASE.'/search?q=vpn')->assertNotFound();
});

it('lists the Events linked to a node, with Clock Skew applied, and leaves rejected ones out', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('ip_address', ['address' => '10.0.0.5']);
    $s->analyst->post(TimelineScene::BASE.'/relationships', ['type' => 'related-to', 'source' => $a, 'target' => $b])->assertCreated();
    TimelineScene::skew($s, $a, 60)->assertOk();
    $late = TimelineScene::event($s, ['description' => 'Late', 'time' => '2026-11-28T03:00:00Z', 'observations' => [$a]]);
    TimelineScene::event($s, ['description' => 'Early', 'time' => '2026-11-28T02:00:00Z', 'observations' => [$a]]);
    $noise = TimelineScene::event($s, ['description' => 'Noise', 'observations' => [$a]], $s->agent);
    $s->analyst->post(TimelineScene::BASE."/review/{$noise}/reject", ['reason' => 'x'])->assertOk();

    $graph = $s->viewer->get(TimelineScene::BASE."/graph?root={$a}")->assertOk();
    $events = Json::rows($graph, 'nodes.0.events');
    expect(array_column($events, 'description'))->toBe(['Early', 'Late'])->and($events[0]['time'])->toBe('2026-11-28T02:01:00Z')->and($events[1]['code'])->toBe($late);
    expect($graph->json('nodes.1.events'))->toBe([]);
});

it('gives each graph node the role its Events link it by, with actor side and basis', function (): void {
    $s = ObservationScene::make();
    $ip = $s->record('ip_address', ['address' => '198.51.100.7']);
    $host = $s->record('host', ['name' => 'app-01']);
    TimelineScene::event($s, ['description' => 'Login', 'actor_side' => 'attacker', 'basis' => 'measured', 'sources' => [$ip], 'targets' => [$host]]);

    $source = Json::rows($s->viewer->get(TimelineScene::BASE."/graph?root={$ip}")->assertOk(), 'nodes.0.events');
    $target = Json::rows($s->viewer->get(TimelineScene::BASE."/graph?root={$host}")->assertOk(), 'nodes.0.events');
    expect($source[0])->toMatchArray(['role' => 'source', 'actor_side' => 'attacker', 'basis' => 'measured'])
        ->and($target[0]['role'])->toBe('target');
});
