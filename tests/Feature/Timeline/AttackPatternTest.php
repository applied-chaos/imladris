<?php

declare(strict_types=1);

use App\Jobs\GenerateTimelineExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const ATTACK_LINKS = TimelineScene::BASE.'/reference-links';
const ATTACK_EVENTS = TimelineScene::BASE.'/events';

/** @return array{0: ObservationScene} a scene with EV-001 and Attack Patterns T1566 and T1021.001 in Reference Data */
function attackScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Remote Desktop Protocol', 'external_id' => 'T1021.001'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();

    return [$s];
}

it('links an Event to Attack Patterns as claims with their own Review State', function (): void {
    [$s] = attackScene();

    $s->analyst->post(ATTACK_EVENTS, ['title' => 'RDP in', 'description' => 'RDP in', 'time' => '2026-11-28T02:25:48Z', 'attack_patterns' => ['T1021.001', 'REF-AP-0001']])->assertCreated()
        ->assertJsonPath('attack_patterns', ['T1021.001', 'T1566']);
    $links = $s->viewer->get(ATTACK_LINKS)->assertOk();
    expect(Json::column($links, 'code'))->toBe(['LK-001', 'LK-002'])->and($links->json('0.source'))->toBe('EVT-001')->and($links->json('0.source_type'))->toBe('event')
        ->and($links->json('0.source_name'))->toBe('RDP in')->and($links->json('0.type'))->toBe('uses')->and($links->json('0.review_state'))->toBe('accepted');

    $s->agent->post(ATTACK_EVENTS, ['title' => 'Beacon', 'description' => 'Beacon', 'time' => '2026-11-28T03:00:00Z', 'attack_patterns' => ['T1566']])->assertCreated();
    $s->viewer->get(ATTACK_LINKS.'?source=EVT-002')->assertJsonPath('0.review_state', 'proposed');
    expect(Json::column($s->viewer->get(ATTACK_LINKS.'?reference=T1566'), 'code'))->toBe(['LK-002', 'LK-003']);
});

it('records an Event link through the Reference Links API with Citations, refusing what an Event cannot do', function (): void {
    [$s] = attackScene();
    $event = TimelineScene::event($s);

    $s->analyst->post(ATTACK_LINKS, ['type' => 'uses', 'source' => $event, 'reference' => 'T1566', 'citations' => [['evidence' => 'EV-001']]])->assertCreated()
        ->assertJsonPath('source_type', 'event')->assertJsonPath('citations.0.evidence', 'EV-001');
    $s->viewer->get(ATTACK_EVENTS."/{$event}")->assertJsonPath('attack_patterns', ['T1566']);

    $s->analyst->post(ATTACK_LINKS, ['type' => 'uses', 'source' => $event, 'reference' => 'T1566'])->assertConflict();
    $s->analyst->post(ATTACK_LINKS, ['type' => 'attributed-to', 'source' => $event, 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(ATTACK_LINKS, ['type' => 'uses', 'source' => $event, 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(ATTACK_LINKS, ['type' => 'uses', 'source' => 'EVT-099', 'reference' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('source');
});

it('replaces the Attack Patterns on edit, withdrawing the links dropped, and refuses an unknown one', function (): void {
    [$s] = attackScene();
    $event = TimelineScene::event($s, ['attack_patterns' => ['T1566']]);

    $s->analyst->patch(ATTACK_EVENTS."/{$event}", ['version' => 1, 'attack_patterns' => ['T1021.001']])->assertOk()
        ->assertJsonPath('attack_patterns', ['T1021.001'])->assertJsonPath('version', 2);
    expect(Json::column($s->viewer->get(ATTACK_LINKS), 'code'))->toBe(['LK-002'])->and(DB::table('reference_links')->count())->toBe(2);
    $s->analyst->patch(ATTACK_EVENTS."/{$event}", ['version' => 2, 'description' => 'Renamed'])->assertOk()->assertJsonPath('attack_patterns', ['T1021.001']);
    $s->analyst->patch(ATTACK_EVENTS."/{$event}", ['version' => 3, 'attack_patterns' => ['T9999']])->assertUnprocessable()->assertJsonValidationErrors('attack_patterns.0');
    $s->analyst->patch(ATTACK_EVENTS."/{$event}", ['version' => 3, 'attack_patterns' => ['REF-IS-01']])->assertUnprocessable();
    $s->analyst->patch(ATTACK_EVENTS."/{$event}", ['version' => 3, 'attack_patterns' => []])->assertOk()->assertJsonPath('attack_patterns', []);
    $s->viewer->get(ATTACK_LINKS)->assertJsonCount(0);
});

it('rolls an Event back when one of its Attack Patterns is unknown', function (): void {
    [$s] = attackScene();

    $s->analyst->post(ATTACK_EVENTS, ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z', 'attack_patterns' => ['T1566', 'T9999']])->assertUnprocessable();
    expect(DB::table('events')->count())->toBe(0)->and(DB::table('reference_links')->count())->toBe(0);
});

it('withdraws an Event\'s links and their Citations when the Event is removed', function (): void {
    [$s] = attackScene();
    $event = TimelineScene::event($s, ['attack_patterns' => ['T1566']]);
    $s->analyst->post(ATTACK_LINKS.'/LK-001/citations', ['evidence' => 'EV-001'])->assertCreated();

    $s->analyst->delete(ATTACK_EVENTS."/{$event}?version=1")->assertNoContent();

    $s->viewer->get(ATTACK_LINKS)->assertJsonCount(0);
    expect(DB::table('citations')->where('claim_type', 'reference_link')->whereNull('deleted_at')->count())->toBe(0);
});

it('filters and shows the Timeline by Attack Pattern', function (): void {
    [$s] = attackScene();
    $a = TimelineScene::event($s, ['description' => 'RDP', 'attack_patterns' => ['T1021.001']]);
    TimelineScene::event($s, ['description' => 'Mail', 'attack_patterns' => ['T1566']]);
    TimelineScene::event($s, ['description' => 'Plain']);

    $t = $s->viewer->get(TimelineScene::BASE.'/timeline?attack_pattern=t1021&columns=event&columns=attack_pattern')->assertOk();
    expect(Json::column($t, 'code', 'events'))->toBe([$a])->and($t->json('events.0.attack_patterns'))->toBe(['T1021.001'])
        ->and(Json::column($t, 'key', 'columns'))->toBe(['time', 'event', 'attack_pattern'])->and(Json::column($t, 'key', 'available_columns'))->toContain('attack_pattern');
    expect(Json::rows($s->viewer->get(TimelineScene::BASE.'/timeline?attack_pattern=t1566'), 'events'))->toHaveCount(1);

    $saved = $s->analyst->post(TimelineScene::BASE.'/timeline/filters', ['name' => 'RDP', 'filters' => ['attack_pattern' => 'T1021']])->assertCreated()->assertJsonPath('filters.attack_pattern', 'T1021');
    expect($saved->json('id'))->toBeString();
});

it('exports the Attack Pattern column', function (): void {
    [$s] = attackScene();
    Storage::fake();
    Queue::fake();
    TimelineScene::event($s, ['attack_patterns' => ['T1021.001']]);
    $id = Json::string($s->viewer->post(TimelineScene::BASE.'/timeline/exports', ['format' => 'csv', 'columns' => ['event', 'attack_pattern']])->assertStatus(202), 'id');

    app()->call([new GenerateTimelineExport($id), 'handle']);

    expect((string) $s->viewer->get(TimelineScene::BASE."/timeline/exports/{$id}/download")->getContent())->toContain("Time,Event,\"Attack Pattern\"\r\n")->toContain('EVT-001,T1021.001');
});

it('lets a Finding cite an Event\'s link and holds its Support while the Event is not accepted', function (): void {
    [$s] = attackScene();
    $event = TimelineScene::event($s, ['attack_patterns' => ['T1566']], $s->agent);
    $s->analyst->post(ATTACK_LINKS.'/LK-001/citations', ['evidence' => 'EV-001'])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/review/LK-001/accept', ['reason' => 'ok'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Phishing in', 'citations' => [['target' => 'LK-001']]])->assertCreated();

    $s->viewer->get(TimelineScene::BASE.'/findings/FD-001')->assertJsonPath('supported', false);

    $s->analyst->post(TimelineScene::BASE."/review/{$event}/reject", ['reason' => 'No'])->assertOk();
    $s->viewer->get(TimelineScene::BASE.'/findings/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected');
});

it('queues an Agent\'s Event link for review', function (): void {
    [$s] = attackScene();
    TimelineScene::event($s, ['attack_patterns' => ['T1566']], $s->agent);

    $queue = $s->viewer->get(TimelineScene::BASE.'/review?kind=reference_link')->assertOk();
    expect(Json::column($queue, 'code', 'items'))->toBe(['LK-001'])->and($queue->json('items.0.claim'))->toBe('Logon uses Phishing');
});

it('names the Attack Patterns on the Event detail, leaving out rejected links', function (): void {
    [$s] = attackScene();
    $event = TimelineScene::event($s, ['attack_patterns' => ['T1021.001', 'T1566']]);

    $s->viewer->get(ATTACK_EVENTS."/{$event}")->assertOk()
        ->assertJsonPath('attack_pattern_names', [['attack_id' => 'T1021.001', 'name' => 'Remote Desktop Protocol'], ['attack_id' => 'T1566', 'name' => 'Phishing']]);

    $s->lead->post(TimelineScene::BASE.'/review/LK-001/reject', ['reason' => 'wrong'])->assertOk();
    $s->viewer->get(ATTACK_EVENTS."/{$event}")->assertJsonPath('attack_patterns', ['T1566'])
        ->assertJsonPath('attack_pattern_names', [['attack_id' => 'T1566', 'name' => 'Phishing']]);
});
