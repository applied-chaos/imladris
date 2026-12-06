<?php

declare(strict_types=1);

use App\Observations\Observation;
use App\Records\ReviewState;
use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const SW_LINKS = '/api/incidents/INC-0001/reference-links';
const SW_EVENTS = '/api/incidents/INC-0001/events';
const SW_FINDINGS = '/api/incidents/INC-0001/findings';
const SW_REVIEW = '/api/incidents/INC-0001/review';
const SW_MERGE = '/api/incidents/INC-0001';
const SW_CITE = [['evidence' => 'EV-001', 'locator' => 'sandbox report']];

/** @return array{0: ObservationScene, 1: string, 2: string} */
function softwareScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Cobalt Strike', 'external_id' => 'S0154'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'tool', 'name' => 'PsExec', 'external_id' => 'S0029'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Remote Services', 'external_id' => 'T1021'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();

    return [$s, $s->record('file', ['name' => 'beacon.exe', 'sha256' => str_repeat('a', 64)]), $s->record('threat_actor', ['name' => 'HERON-7'])];
}

it('records a File as a sample of Malware or a Tool, a claim with Citations, and one link per File and item', function (): void {
    [$s, $file, $actor] = softwareScene();

    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0154', 'confidence' => 80, 'citations' => SW_CITE])->assertCreated()
        ->assertJsonPath('code', 'LK-001')->assertJsonPath('type', 'sample-of')->assertJsonPath('source_type', 'observation')->assertJsonPath('source_name', 'beacon.exe')
        ->assertJsonPath('reference.name', 'Cobalt Strike')->assertJsonPath('review_state', 'accepted')->assertJsonPath('citations.0.locator', 'sandbox report');
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'REF-TL-0001'])->assertCreated()->assertJsonPath('code', 'LK-002');
    $s->agent->post(SW_LINKS, ['type' => 'sample-of', 'source' => $s->record('file', ['name' => 'x.dll', 'sha256' => str_repeat('b', 64)]), 'reference' => 'S0154'])->assertCreated()->assertJsonPath('review_state', 'proposed');

    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0154'])->assertConflict();
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $actor, 'reference' => 'S0154'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'T1021'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(SW_LINKS, ['type' => 'uses', 'source' => $file, 'reference' => 'S0154'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(SW_LINKS, ['type' => 'attributed-to', 'source' => $file, 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => 'EVT-001', 'reference' => 'S0154'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => 'FD-001', 'reference' => 'S0154'])->assertUnprocessable()->assertJsonValidationErrors('source');
    $s->viewer->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0029'])->assertForbidden();

    expect(Json::column($s->viewer->get(SW_LINKS.'?reference=S0154'), 'code'))->toBe(['LK-001', 'LK-003'])
        ->and(Json::column($s->viewer->get(SW_LINKS."?source={$file}"), 'code'))->toBe(['LK-001', 'LK-002']);
    $s->analyst->delete(SW_LINKS.'/LK-002?version=1')->assertNoContent();
    $s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'REF-TL-0001'])->assertCreated();
});

it('lets a Threat Actor, an Event and a Finding use Malware and Tools through the Reference Links API', function (): void {
    [$s, , $actor] = softwareScene();
    $event = TimelineScene::event($s);
    $s->analyst->post(SW_FINDINGS, ['statement' => 'Beacon on fs-01', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    foreach ([$actor, $event, 'FD-001'] as $source) {
        $s->analyst->post(SW_LINKS, ['type' => 'uses', 'source' => $source, 'reference' => 'S0154', 'citations' => SW_CITE])->assertCreated()->assertJsonPath('reference.kind', 'malware');
    }
    $s->analyst->post(SW_LINKS, ['type' => 'uses', 'source' => $actor, 'reference' => 'REF-TL-0001'])->assertCreated()->assertJsonPath('reference.kind', 'tool');
    $s->analyst->post(SW_LINKS, ['type' => 'uses', 'source' => $actor, 'reference' => 'T1021'])->assertCreated();
    $s->analyst->post(SW_LINKS, ['type' => 'uses', 'source' => $actor, 'reference' => 'REF-IS-01'])->assertUnprocessable()->assertJsonValidationErrors('reference');
    $s->analyst->post(SW_LINKS, ['type' => 'attributed-to', 'source' => $actor, 'reference' => 'S0154'])->assertUnprocessable()->assertJsonValidationErrors('reference');
});

it('takes software on an Event beside Attack Patterns and keeps the two lists apart', function (): void {
    [$s] = softwareScene();

    $s->analyst->post(SW_EVENTS, ['title' => 'Beacon launched', 'description' => 'Beacon launched', 'time' => '2026-11-28T02:25:48Z', 'attack_patterns' => ['T1021'], 'software' => ['S0154', 'REF-TL-0001']])->assertCreated()
        ->assertJsonPath('attack_patterns', ['T1021'])->assertJsonPath('software', ['S0154', 'S0029'])->assertJsonPath('version', 1);
    $s->viewer->get(SW_EVENTS.'/EVT-001')->assertOk()->assertJsonPath('software', ['S0154', 'S0029']);
    expect(Json::column($s->viewer->get(SW_LINKS), 'code'))->toBe(['LK-001', 'LK-002', 'LK-003']);
    $s->viewer->get('/api/incidents/INC-0001/timeline')->assertOk()->assertJsonPath('events.0.software', ['S0154', 'S0029']);

    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 1, 'software' => ['S0154']])->assertOk()
        ->assertJsonPath('software', ['S0154'])->assertJsonPath('attack_patterns', ['T1021'])->assertJsonPath('version', 2);
    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 2, 'attack_patterns' => []])->assertOk()
        ->assertJsonPath('attack_patterns', [])->assertJsonPath('software', ['S0154']);
    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 3, 'description' => 'Renamed'])->assertOk()->assertJsonPath('software', ['S0154']);
    $s->viewer->get(SW_LINKS)->assertJsonCount(1)->assertJsonPath('0.reference.external_id', 'S0154');

    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 4, 'software' => ['T1021']])->assertUnprocessable()->assertJsonValidationErrors('software.0');
    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 4, 'attack_patterns' => ['S0154']])->assertUnprocessable()->assertJsonValidationErrors('attack_patterns.0');
    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 4, 'software' => ['S9999']])->assertUnprocessable()->assertJsonValidationErrors('software.0');
    $s->analyst->post(SW_EVENTS, ['title' => 'x', 'description' => 'x', 'time' => '2026-11-28T02:25:48Z', 'software' => ['S0154', 'S9999']])->assertUnprocessable();
    expect(DB::table('events')->count())->toBe(1);

    $s->viewer->get('/api/incidents/INC-0001/timeline?attack_pattern=S0154')->assertOk()->assertJsonPath('matched', 0);
    $s->analyst->patch(SW_EVENTS.'/EVT-001', ['version' => 4, 'software' => []])->assertOk()->assertJsonPath('software', []);
    $s->viewer->get(SW_LINKS)->assertJsonCount(0);
});

it('reviews a File link like any claim: accepted needs Support, and a Finding resting on it needs its File accepted', function (): void {
    [$s, $file] = softwareScene();
    $s->agent->post(SW_LINKS, ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0154'])->assertCreated()->assertJsonPath('review_state', 'proposed');

    $s->analyst->post(SW_REVIEW.'/LK-001/accept')->assertConflict();
    $s->analyst->post(SW_LINKS.'/LK-001/citations', ['evidence' => 'EV-001'])->assertCreated();
    $s->viewer->get(SW_REVIEW.'?kind=reference_link')->assertOk()->assertJsonPath('items.0.code', 'LK-001');
    $s->analyst->post(SW_REVIEW.'/LK-001/accept')->assertOk()->assertJsonPath('review_state', 'accepted');

    $s->analyst->post(SW_FINDINGS, ['statement' => 'beacon.exe is Cobalt Strike', 'citations' => [['target' => 'LK-001']]])->assertCreated()->assertJsonPath('supported', true);
    Observation::query()->where('code', $file)->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(SW_FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected');
    Observation::query()->where('code', $file)->update(['review_state' => ReviewState::Accepted]);
    $s->viewer->get(SW_FINDINGS.'/FD-001')->assertJsonPath('supported', true);

    $s->analyst->post(SW_REVIEW.'/LK-001/reject', ['reason' => 'packer FP'])->assertOk();
    $s->viewer->get(SW_FINDINGS.'/FD-001')->assertJsonPath('supported', false);
});

it('moves a File\'s sample-of links to the survivor, drops one it already has, and restores both on reverse', function (): void {
    [$s, $a] = softwareScene();
    $b = $s->record('file', ['name' => 'beacon2.exe', 'sha256' => str_repeat('c', 64)]);
    $link = static fn (string $source, string $reference): string => Json::string($s->analyst->post(SW_LINKS, ['type' => 'sample-of', 'source' => $source, 'reference' => $reference, 'citations' => SW_CITE])->assertCreated(), 'code');
    $link($a, 'S0154');
    $moves = $link($b, 'S0029');
    $dupe = $link($b, 'S0154');
    $body = [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor', 'sha256' => 'survivor'], 'citations' => SW_CITE];

    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk();
    $links = array_column(Json::rows($preview, 'moves'), null, 'name')['reference_links'];
    expect($links['count'])->toBe(1)->and($links['collisions'])->toBe([['absorbed' => $dupe, 'survivor' => 'LK-001']]);

    $id = Json::string($s->analyst->post(SW_MERGE."/observations/{$b}/merge", $body)->assertCreated(), 'id');
    expect(Json::column($s->get("reference-links?source={$a}"), 'code'))->toBe(['LK-001', $moves]);

    $s->analyst->post(SW_MERGE."/merges/{$id}/reverse")->assertOk();
    expect(Json::column($s->get("reference-links?source={$a}"), 'code'))->toBe(['LK-001'])
        ->and(Json::column($s->get("reference-links?source={$b}"), 'code'))->toBe([$moves, $dupe]);
});

it('imports sample-of and software links by bundle id and ATT&CK id, matches them on a rerun and rolls them back', function (): void {
    [$s] = softwareScene();
    $sha = ObservationScene::evidence('EV-002')->sha256;
    $cite = [['evidence' => 'EV-002', 'sha256' => $sha]];
    $records = [
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'sample-of', 'source' => 'f1', 'reference' => 'S0154', 'confidence' => 70, 'citations' => $cite],
        ['type' => 'reference_link', 'id' => 'l2', 'link_type' => 'sample-of', 'source' => 'f1', 'reference' => 'REF-TL-0001'],
        ['type' => 'reference_link', 'id' => 'l3', 'link_type' => 'uses', 'source' => 'e1', 'reference' => 'S0029'],
        ['type' => 'event', 'id' => 'e1', 'description' => 'Beacon launched', 'time' => '2026-12-04T10:00:00Z', 'software' => ['S0154'], 'citations' => $cite],
        ['type' => 'observation', 'id' => 'f1', 'data' => ['kind' => 'file', 'name' => 'beacon.exe', 'sha256' => str_repeat('d', 64)]],
    ];

    Bundles::push($s->analyst, Bundles::make($records))->assertCreated()->assertJsonPath('batch.status', 'succeeded')->assertJsonPath('batch.created', 5);
    expect(DB::table('reference_links')->where('type', 'sample-of')->count())->toBe(2)->and(DB::table('reference_links')->where('type', 'uses')->count())->toBe(2);
    $s->viewer->get(SW_EVENTS.'/EVT-001')->assertJsonPath('software', ['S0154', 'S0029']);

    Bundles::push($s->analyst, Bundles::make($records, 'second run'))->assertCreated()->assertJsonPath('batch.created', 0)->assertJsonPath('batch.matched', 5);
    expect(DB::table('reference_links')->count())->toBe(4);

    Bundles::push($s->analyst, Bundles::make([['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'sample-of', 'source' => 'f1', 'reference' => 'T1021'], Bundles::host('f1', 'fs-01')], 'bad'))
        ->assertUnprocessable();
    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/rollback', ['confirm' => 'IM-001'])->assertOk();
    expect(DB::table('reference_links')->whereNull('deleted_at')->count())->toBe(0);
});
