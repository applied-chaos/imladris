<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/**
 * A Host, its Clock Skew, an Event on it that uses an Attack Pattern, and a Finding citing the Event; EV-001 backs them.
 *
 * @return array<string, mixed>
 */
function timelineBundle(string $sha, string $source = 'EDR export', int $offset = -120): array
{
    $cite = [['evidence' => 'EV-001', 'sha256' => $sha]];

    return Bundles::make([
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'Logon preceded the beacon', 'citations' => [['target' => 'e1']]],
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'uses', 'source' => 'e1', 'reference' => 'T1566', 'citations' => $cite],
        ['type' => 'event', 'id' => 'e1', 'description' => 'Logon from 203.0.113.9', 'time' => '2026-12-04T10:00:00Z', 'kind' => 'authentication', 'precision' => 'minute', 'observations' => ['h1'], 'attack_patterns' => ['T1566'], 'citations' => $cite],
        ['type' => 'clock_skew', 'id' => 's1', 'host' => 'h1', 'offset_seconds' => $offset, 'note' => 'NTP drift', 'citations' => $cite],
        Bundles::host('h1', 'fs-01'),
    ], $source);
}

function timelineScene(): ObservationScene
{
    $s = ObservationScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    return $s;
}

it('loads Events and Clock Skews with their links, Citations and Attack Patterns', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;

    Bundles::push($s->analyst, timelineBundle($sha))->assertCreated()
        ->assertJsonPath('batch.records', 5)->assertJsonPath('batch.created', 4)->assertJsonPath('batch.matched', 1);

    expect(DB::table('events')->count())->toBe(1)->and(DB::table('event_links')->count())->toBe(1)->and(DB::table('clock_skews')->value('offset_seconds'))->toBe(-120)
        ->and(DB::table('reference_links')->where('source_type', 'event')->count())->toBe(1)->and(DB::table('finding_citations')->where('target_type', 'event')->count())->toBe(1);
    $s->get('events/EVT-001')->assertOk()->assertJsonPath('description', 'Logon from 203.0.113.9')->assertJsonPath('kind', 'authentication');
    $s->get('imports/IM-001/records?type=event')->assertOk()->assertJsonPath('items.0.code', 'EVT-001')->assertJsonPath('items.0.record', 'Logon from 203.0.113.9')
        ->assertJsonPath('items.0.warnings.0', 'minute precision');
});

it('matches an Event and a Clock Skew that already exist', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, timelineBundle($sha))->assertCreated();

    Bundles::push($s->analyst, timelineBundle($sha, 'second source'))->assertCreated()->assertJsonPath('batch.created', 0)->assertJsonPath('batch.matched', 5);

    expect(DB::table('events')->count())->toBe(1)->and(DB::table('clock_skews')->count())->toBe(1);
});

it('refuses a different Clock Skew for a Host that has one', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, timelineBundle($sha))->assertCreated();
    expect(Bundles::problems(Bundles::push($s->analyst, timelineBundle($sha, 'other', 300))->assertUnprocessable()))->toContain('record s1')->toContain('already has a Clock Skew');
});

it('refuses an Event whose end is before its start, naming the record', function (): void {
    $s = timelineScene();
    ObservationScene::evidence();

    $bundle = Bundles::make([['type' => 'event', 'id' => 'e1', 'description' => 'Odd', 'time' => '2026-12-04T10:00:00Z', 'end_time' => '2026-12-04T09:00:00Z']]);

    expect(Bundles::problems(Bundles::push($s->analyst, $bundle)->assertUnprocessable()))->toContain('record e1')->and(DB::table('events')->count())->toBe(0);
});

it('rolls Events and Clock Skews back and restores them, Hosts first', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, timelineBundle($sha))->assertCreated();
    $im = '/api/incidents/INC-0001/imports/IM-001';

    $s->viewer->get("{$im}/rollback-preview")->assertOk()->assertJsonPath('counts.event', 1)->assertJsonPath('counts.clock_skew', 1);
    $s->analyst->post("{$im}/rollback", ['confirm' => 'IM-001'])->assertOk();

    expect(DB::table('events')->whereNull('deleted_at')->count())->toBe(0)->and(DB::table('event_links')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('clock_skews')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('reference_links')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0);

    $s->analyst->post("{$im}/records/EVT-001/restore")->assertConflict();
    $s->analyst->post("{$im}/records/HO-001/restore")->assertOk();
    $s->analyst->post("{$im}/records/EVT-001/restore")->assertOk();
    $s->analyst->post("{$im}/records/CS-001/restore")->assertOk();

    expect(DB::table('events')->whereNull('deleted_at')->count())->toBe(1)->and(DB::table('event_links')->whereNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('clock_skews')->whereNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('reference_links')->where('source_type', 'event')->whereNull('deleted_at')->count())->toBe(1);
});

it('previews the Events and Clock Skews of others that depend on an Import', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01')]))->assertCreated();
    $s->lead->post('/api/incidents/INC-0001/events', ['title' => 'Lead logged this', 'description' => 'Lead logged this', 'time' => '2026-12-04T10:00:00Z', 'observations' => ['HO-001']])->assertCreated();

    $s->viewer->get('/api/incidents/INC-0001/imports/IM-001/rollback-preview')->assertOk()->assertJsonPath('dependents.0.claim', 'EVT-001')->assertJsonPath('dependents.0.cites', 'HO-001');
});

it('shows imported Events in the review queue with their Import and accepts them with it', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->agent, timelineBundle($sha))->assertCreated();

    $codes = Json::column($s->analyst->get('/api/incidents/INC-0001/review?import=IM-001')->assertOk(), 'code', 'items');
    expect($codes)->toContain('EVT-001')->toContain('CS-001');
    $s->analyst->get('/api/incidents/INC-0001/review/EVT-001')->assertOk()->assertJsonPath('import_code', 'IM-001');

    $accepted = $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk()->json('accepted');
    expect($accepted)->toContain('EVT-001')->toContain('CS-001')->toContain('FD-001')
        ->and(DB::table('events')->value('review_state'))->toBe('accepted')->and(DB::table('clock_skews')->value('review_state'))->toBe('accepted');
});

it('lets a Finding cite an imported Event and a Reference Link start from one', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;

    Bundles::push($s->analyst, timelineBundle($sha))->assertCreated();

    $s->get('findings/FD-001')->assertOk()->assertJsonPath('support.supported', true);
});

it('loads a Finding that uses an Attack Pattern, rolls it back with the link and restores both', function (): void {
    $s = timelineScene();
    $sha = ObservationScene::evidence()->sha256;
    $bundle = Bundles::make([
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'uses', 'source' => 'f1', 'reference' => 'T1566', 'citations' => [['evidence' => 'EV-001', 'sha256' => $sha]]],
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'Phishing led in', 'citations' => [['target' => 'l1']]],
    ]);

    Bundles::push($s->analyst, $bundle)->assertCreated()->assertJsonPath('batch.created', 2);
    expect(DB::table('reference_links')->where('source_type', 'finding')->count())->toBe(1);

    $im = '/api/incidents/INC-0001/imports/IM-001';
    $s->analyst->post("{$im}/rollback", ['confirm' => 'IM-001'])->assertOk();
    expect(DB::table('reference_links')->whereNull('deleted_at')->count())->toBe(0)->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0);

    $s->analyst->post("{$im}/records/LK-001/restore")->assertConflict();
    $s->analyst->post("{$im}/records/FD-001/restore")->assertOk();
    expect(DB::table('reference_links')->whereNull('deleted_at')->count())->toBe(1)->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(1);
});
