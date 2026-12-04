<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const FD_LINKS = TimelineScene::BASE.'/reference-links';
const FD_BASE = TimelineScene::BASE;

function findingLinkScene(): ObservationScene
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();

    return $s;
}

it('lets a Finding use an Attack Pattern and nothing else', function (): void {
    $s = findingLinkScene();
    $s->analyst->post(FD_BASE.'/findings', ['statement' => 'Phishing in', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    $s->analyst->post(FD_LINKS, ['type' => 'uses', 'source' => 'FD-001', 'reference' => 'T1566', 'citations' => [['evidence' => 'EV-001']]])->assertCreated()
        ->assertJsonPath('source_type', 'finding')->assertJsonPath('source', 'FD-001')->assertJsonPath('source_name', 'Phishing in');
    $s->analyst->post(FD_LINKS, ['type' => 'uses', 'source' => 'FD-001', 'reference' => 'T1566'])->assertConflict();
    $s->analyst->post(FD_LINKS, ['type' => 'attributed-to', 'source' => 'FD-001', 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(FD_LINKS, ['type' => 'uses', 'source' => 'FD-099', 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('source');
});

it('holds a Finding link in the review queue and refuses it once its Finding is rejected', function (): void {
    $s = findingLinkScene();
    $s->agent->post(FD_BASE.'/findings', ['statement' => 'Phishing in', 'citations' => [['target' => 'EV-001']]])->assertCreated()->assertJsonPath('review_state', 'proposed');
    $s->agent->post(FD_LINKS, ['type' => 'uses', 'source' => 'FD-001', 'reference' => 'T1566', 'citations' => [['evidence' => 'EV-001']]])->assertCreated()
        ->assertJsonPath('review_state', 'proposed');

    expect(Json::column($s->analyst->get(FD_BASE.'/review'), 'code', 'items'))->toContain('LK-001');

    $s->analyst->post(FD_BASE.'/review/FD-001/reject', ['reason' => 'wrong'])->assertOk();
    $s->analyst->post(FD_BASE.'/review/LK-001/accept', ['reason' => 'ok'])->assertConflict();
});

it('withdraws a Finding\'s links when the Finding is removed', function (): void {
    $s = findingLinkScene();
    $s->analyst->post(FD_BASE.'/findings', ['statement' => 'Phishing in'])->assertCreated();
    $s->analyst->post(FD_LINKS, ['type' => 'uses', 'source' => 'FD-001', 'reference' => 'T1566'])->assertCreated();

    $s->analyst->delete(FD_BASE.'/findings/FD-001?version=1')->assertNoContent();

    $s->viewer->get(FD_LINKS)->assertJsonCount(0);
    expect(DB::table('reference_links')->whereNull('deleted_at')->count())->toBe(0);
});

it('finds a Reference Link and a Clock Skew by search', function (): void {
    $s = findingLinkScene();
    $event = TimelineScene::event($s, ['attack_patterns' => ['T1566']]);
    $host = $s->record('host', ['name' => 'fs-01']);
    TimelineScene::skew($s, $host, 90)->assertOk();

    $link = Json::rows($s->viewer->get(FD_BASE.'/search?q=LK-001'), 'hits');
    expect($link)->toHaveCount(1)->and($link[0]['kind'])->toBe('reference_link')->and($link[0]['path'])->toBe('/incidents/INC-0001/events/'.$event);
    $byName = Json::column($s->viewer->get(FD_BASE.'/search?q=phishing'), 'kind', 'hits');
    expect($byName)->toContain('reference_link');
    $skew = Json::rows($s->viewer->get(FD_BASE.'/search?q=CS-001'), 'hits');
    expect($skew)->toHaveCount(1)->and($skew[0]['kind'])->toBe('clock_skew')->and($skew[0]['path'])->toBe('/incidents/INC-0001/observations/'.$host);
});
