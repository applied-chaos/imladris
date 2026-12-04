<?php

declare(strict_types=1);

use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const TIMELINE_REVIEW = TimelineScene::BASE.'/review';

it('queues an Agent\'s Event and Clock Skew for review with Support only asked of the Event', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'fs-01']);
    $cited = TimelineScene::event($s, ['observations' => ['HO-001'], 'citations' => [['evidence' => 'EV-001']]], $s->agent);
    $bare = TimelineScene::event($s, ['description' => 'Beacon'], $s->agent);
    TimelineScene::skew($s, 'HO-001', 120, as: $s->agent)->assertOk();

    $queue = $s->viewer->get(TIMELINE_REVIEW)->assertOk();
    expect(Json::column($queue, 'code', 'items'))->toEqualCanonicalizing([$cited, $bare, 'CS-001'])
        ->and($queue->json('counts.event'))->toBe(2)->and($queue->json('counts.clock_skew'))->toBe(1);
    $skew = Json::rows($s->viewer->get(TIMELINE_REVIEW.'?kind=clock_skew'), 'items')[0];
    expect($skew['claim'])->toBe('fs-01 +2m')->and($skew['support'])->toBeNull();
    $event = Json::rows($s->viewer->get(TIMELINE_REVIEW.'?kind=event'), 'items');
    $support = array_column($event, 'support', 'code');
    ksort($support);
    expect($support)->toBe([$cited => 'supported', $bare => 'unsupported']);
});

it('accepts a cited Event, refuses an uncited one and lets an accepted Clock Skew shift times', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'fs-01']);
    $cited = TimelineScene::event($s, ['observations' => ['HO-001'], 'citations' => [['evidence' => 'EV-001']]], $s->agent);
    $bare = TimelineScene::event($s, ['description' => 'Beacon'], $s->agent);
    TimelineScene::skew($s, 'HO-001', 120, as: $s->agent)->assertOk();
    $s->viewer->get(TimelineScene::BASE."/events/{$cited}")->assertJsonPath('time', '2026-11-28T02:25:48Z');

    $s->analyst->post(TIMELINE_REVIEW."/{$bare}/accept", ['reason' => 'ok'])->assertConflict();
    $s->analyst->post(TIMELINE_REVIEW."/{$cited}/accept", ['reason' => 'Matches the log'])->assertOk()->assertJsonPath('review_state', 'accepted')->assertJsonPath('author', 'agent:triage-bot');
    $s->analyst->post(TIMELINE_REVIEW.'/CS-001/accept', ['reason' => 'NTP log agrees'])->assertOk()->assertJsonPath('review_state', 'accepted');

    $s->viewer->get(TimelineScene::BASE."/events/{$cited}")->assertJsonPath('review_state', 'accepted')->assertJsonPath('time', '2026-11-28T02:27:48Z');
    $s->analyst->post(TIMELINE_REVIEW."/{$bare}/reject", ['reason' => 'Noise'])->assertOk()->assertJsonPath('review_state', 'rejected');
    $s->viewer->get(TimelineScene::BASE.'/timeline?review_state=rejected')->assertJsonPath('matched', 1);
});

it('breaks a Finding\'s Support when the Event it cites is rejected, naming who rejected it', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $event = TimelineScene::event($s, ['citations' => [['evidence' => 'EV-001']]], $s->agent);
    $s->analyst->post(TIMELINE_REVIEW."/{$event}/accept", ['reason' => 'Checked'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Seen', 'citations' => [['target' => $event]]])->assertCreated()->assertJsonPath('supported', true);

    $s->analyst->post(TIMELINE_REVIEW."/{$event}/reject", ['reason' => 'Wrong host'])->assertOk();

    $s->viewer->get(TimelineScene::BASE.'/findings/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected')
        ->assertJsonPath('support.problems.0.detail', "rejected link: {$event} rejected by analyst");
});
