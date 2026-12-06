<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const DEP = '/api/incidents/INC-0001/imports/IM-001';

/** @return array{0: ObservationScene} */
function adr0039WorkedExample(): array
{
    $s = ObservationScene::make();
    $evidence = ObservationScene::evidence();
    $cite = [['evidence' => 'EV-001', 'sha256' => $evidence->sha256]];
    $push = static fn (Api $as, string $source, array $records) => Bundles::push($as, ['bundle_version' => '2.0', 'source' => $source, 'records' => $records])->assertCreated();

    $push($s->analyst, 'nmap', [
        Bundles::host('h1', 'fs-01'),
        Bundles::ip('ip1', '203.0.113.9'),
        ['type' => 'observation', 'id' => 'sv1', 'data' => ['kind' => 'service', 'port' => 445, 'protocol' => 'tcp', 'host' => 'h1']],
    ]);
    $push($s->analyst, 'evtx', [
        ['type' => 'event', 'id' => 'e1', 'description' => 'Logon on fs-01', 'time' => '2026-12-04T10:00:00Z', 'kind' => 'authentication', 'observations' => ['HO-001']],
        ['type' => 'observation', 'id' => 'p1', 'data' => ['kind' => 'process', 'host' => 'HO-001', 'pid' => 4242, 'process_guid' => '{P-1}']],
    ]);
    $push($s->agent, 'imladris enrich', [
        ['type' => 'verdict', 'id' => 'v1', 'observation' => 'IP-001', 'verdict' => 'malicious', 'citations' => $cite],
    ]);
    $push($s->analyst, 'csv', [
        ['type' => 'event', 'id' => 'e2', 'description' => 'Process started', 'time' => '2026-12-04T10:05:00Z', 'kind' => 'execution', 'observations' => ['PR-001']],
    ]);
    $push($s->analyst, 'nmap other subnet', [Bundles::host('h2', 'fs-02')]);
    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'related-to', 'source' => 'HO-002', 'target' => 'HO-001', 'citations' => [['evidence' => 'EV-001']]])
        ->assertCreated()->assertJsonPath('code', 'RL-001');

    return [$s];
}

it('previews the dependent Imports newest first, with counts and the blockers', function (): void {
    [$s] = adr0039WorkedExample();

    $preview = $s->viewer->get(DEP.'/rollback-preview?with_dependents=1')->assertOk()->assertJsonPath('code', 'IM-001');
    expect(Json::column($preview, 'code', 'imports'))->toBe(['IM-004', 'IM-003', 'IM-002', 'IM-001'])
        ->and(Json::column($preview, 'claim', 'blockers'))->toBe(['RL-001']);
    $preview->assertJsonPath('imports.3.counts.observation', 3)->assertJsonPath('imports.3.total', 3)
        ->assertJsonPath('imports.2.counts.event', 1)->assertJsonPath('imports.2.counts.observation', 1)
        ->assertJsonPath('imports.1.author', 'agent:triage-bot')
        ->assertJsonPath('total', 7)
        ->assertJsonPath('blockers.0.author', 'analyst')->assertJsonPath('blockers.0.cites', 'HO-001')->assertJsonPath('blockers.0.kind', 'relationship');

    $s->viewer->get(DEP.'/rollback-preview')->assertOk()->assertJsonMissingPath('imports')->assertJsonPath('total', 3);
});

it('refuses while a blocker stands, then rolls the set back as one audited operation', function (): void {
    [$s] = adr0039WorkedExample();

    $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertConflict()->assertJsonPath('codes', ['RL-001']);
    expect(DB::table('imports')->whereNotNull('rolled_back_at')->count())->toBe(0);

    $s->analyst->delete('/api/incidents/INC-0001/relationships/RL-001?version=1')->assertSuccessful();
    $done = $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertOk()
        ->assertJsonPath('root', 'IM-001')->assertJsonPath('rolled_back_by', 'lead');
    expect(Json::column($done, 'code', 'imports'))->toBe(['IM-004', 'IM-003', 'IM-002', 'IM-001']);

    $rollback = DB::table('import_rollbacks')->sole();
    expect(json_decode(is_string($rollback->import_codes) ? $rollback->import_codes : '', true))->toBe(['IM-004', 'IM-003', 'IM-002', 'IM-001'])
        ->and(DB::table('imports')->where('rollback_id', $rollback->id)->orderBy('code')->pluck('code')->all())->toBe(['IM-001', 'IM-002', 'IM-003', 'IM-004'])
        ->and(DB::table('imports')->whereNotNull('rolled_back_at')->distinct()->count('rolled_back_at'))->toBe(1)
        ->and(DB::table('imports')->where('code', 'IM-005')->value('rolled_back_at'))->toBeNull()
        ->and(DB::table('observations')->whereNull('deleted_at')->pluck('code')->all())->toBe(['HO-002'])
        ->and(DB::table('events')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('verdicts')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('evidence')->whereNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('audit_log')->where('entity_type', 'import_rollbacks')->where('incident_id', $rollback->incident_id)->pluck('action')->all())->toBe(['created']);

    $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertConflict();
});

it('restores records across the Imports of a dependent rollback in dependency order', function (): void {
    [$s] = adr0039WorkedExample();
    $s->analyst->delete('/api/incidents/INC-0001/relationships/RL-001?version=1')->assertSuccessful();
    $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertOk();

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-002/records/EVT-001/restore')->assertConflict()
        ->assertJsonPath('message', 'Restore HO-001 first')->assertJsonPath('codes', ['HO-001']);
    $s->analyst->post(DEP.'/records/HO-001/restore')->assertOk();
    $s->analyst->post('/api/incidents/INC-0001/imports/IM-002/records/EVT-001/restore')->assertOk();
});

it('lets only a human Lead roll back with dependents', function (): void {
    [$s] = adr0039WorkedExample();
    $s->analyst->delete('/api/incidents/INC-0001/relationships/RL-001?version=1')->assertSuccessful();

    $s->analyst->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertForbidden();
    $s->agent->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertForbidden();
    $s->viewer->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertForbidden();
    $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-002', 'with_dependents' => true])->assertUnprocessable();
    $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => 'perhaps'])->assertUnprocessable();
    expect(DB::table('imports')->whereNotNull('rolled_back_at')->count())->toBe(0);
});

it('ignores Imports already rolled back, and blocks on a record restored from one by hand', function (): void {
    [$s] = adr0039WorkedExample();
    $s->analyst->delete('/api/incidents/INC-0001/relationships/RL-001?version=1')->assertSuccessful();
    $s->lead->post('/api/incidents/INC-0001/imports/IM-003/rollback', ['confirm' => 'IM-003'])->assertOk();

    $preview = $s->viewer->get(DEP.'/rollback-preview?with_dependents=1')->assertOk();
    expect(Json::column($preview, 'code', 'imports'))->toBe(['IM-004', 'IM-002', 'IM-001'])
        ->and(Json::rows($preview, 'blockers'))->toBe([]);

    $s->lead->post('/api/incidents/INC-0001/imports/IM-003/records/VD-001/restore')->assertOk();
    $preview = $s->viewer->get(DEP.'/rollback-preview?with_dependents=1')->assertOk();
    expect(Json::column($preview, 'claim', 'blockers'))->toBe(['VD-001']);
    $s->lead->post(DEP.'/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertConflict()->assertJsonPath('codes', ['VD-001']);
});

it('joins an Import that only matched a record the set created', function (): void {
    $s = ObservationScene::make();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01')], 'first'))->assertCreated();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9')], 'second'))->assertCreated()->assertJsonPath('batch.matched', 1);

    expect(Json::column($s->viewer->get(DEP.'/rollback-preview?with_dependents=1')->assertOk(), 'code', 'imports'))->toBe(['IM-002', 'IM-001']);
});
