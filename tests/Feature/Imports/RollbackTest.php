<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const IM1 = '/api/incidents/INC-0001/imports/IM-001';

/**
 * An Import of a Host, an IP and a Relationship, each cited, plus a Finding; EV-001 is the Evidence.
 *
 * @return array{0: ObservationScene, 1: Illuminate\Testing\TestResponse}
 */
function importedScene(): array
{
    $s = ObservationScene::make();
    $evidence = ObservationScene::evidence();
    $cite = [['evidence' => 'EV-001', 'sha256' => $evidence->sha256]];
    $response = $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([
        Bundles::host('h1', 'fs-01', ['citations' => $cite]),
        Bundles::ip('ip1', '203.0.113.9'),
        ['type' => 'relationship', 'id' => 'r1', 'relationship_type' => 'assigned-to', 'source' => 'ip1', 'target' => 'h1', 'citations' => $cite],
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'The host held the address', 'citations' => [['target' => 'r1'], ['target' => 'EV-001']]],
    ]), JSON_THROW_ON_ERROR))->assertCreated();

    return [$s, $response];
}

it('lists what an Import created with state, outcome and a line per record', function (): void {
    [$s] = importedScene();

    $rows = Json::rows($s->viewer->get(IM1.'/records')->assertOk()->assertJsonPath('total', 4), 'items');
    expect(array_column($rows, 'code'))->toBe(['HO-001', 'IP-001', 'RL-001', 'FD-001'])
        ->and($rows[0]['record'])->toBe('fs-01')->and($rows[2]['record'])->toBe('IP-001 assigned-to HO-001')->and($rows[3]['record'])->toBe('The host held the address')
        ->and($rows[0]['outcome'])->toBe('created')->and($rows[0]['tombstoned'])->toBeFalse();
    expect(Json::column($s->viewer->get(IM1.'/records?type=relationship'), 'code', 'items'))->toBe(['RL-001'])
        ->and(Json::column($s->viewer->get(IM1.'/records?review_state=proposed'), 'code', 'items'))->toBe([]);
});

it('previews a rollback with counts and the claims by others that depend on it', function (): void {
    [$s] = importedScene();
    $s->analyst->post('/api/incidents/INC-0001/observations/IP-001/verdicts', ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->lead->post('/api/incidents/INC-0001/findings', ['statement' => 'Lead cites it', 'citations' => [['target' => 'RL-001']]])->assertCreated();

    $s->viewer->get(IM1.'/rollback-preview')->assertOk()
        ->assertJsonPath('total', 4)->assertJsonPath('counts.observation', 2)->assertJsonPath('counts.relationship', 1)->assertJsonPath('counts.finding', 1)
        ->assertJsonCount(2, 'dependents')
        ->assertJsonPath('dependents.0.claim', fn (string $c): bool => in_array($c, ['VD-001', 'FD-002'], true))
        ->assertJsonPath('dependents.0.effect', 'cited record tombstoned');
});

it('rolls an Import back as one step, keeps Evidence, and needs the code typed', function (): void {
    [$s] = importedScene();

    $s->analyst->post(IM1.'/rollback', [])->assertUnprocessable();
    $s->analyst->post(IM1.'/rollback', ['confirm' => 'IM-002'])->assertUnprocessable();
    $s->analyst->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertOk()->assertJsonPath('rolled_back_by', 'analyst');

    expect(DB::table('observations')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('relationships')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('findings')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('finding_links')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('evidence')->whereNull('deleted_at')->count())->toBe(1);
    $s->viewer->get(IM1.'/records')->assertJsonPath('items.0.tombstoned', true);
    $s->analyst->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertConflict();
});

it('lets only a Lead or the Import author roll it back, and never an Agent', function (): void {
    [$s] = importedScene();
    $s->viewer->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertForbidden();
    $s->agent->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertForbidden();
    $s->outsider->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertNotFound();

    $s->lead->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertOk();
});

it('restores one rolled-back record with its Citations, Observations before the claims that use them', function (): void {
    [$s] = importedScene();
    $s->analyst->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertOk();

    $s->analyst->post(IM1.'/records/RL-001/restore')->assertConflict();
    $s->analyst->post(IM1.'/records/HO-001/restore')->assertOk()->assertJsonPath('tombstoned', false);
    $s->analyst->post(IM1.'/records/IP-001/restore')->assertOk();
    $s->analyst->post(IM1.'/records/RL-001/restore')->assertOk();

    expect(DB::table('observations')->whereNull('deleted_at')->count())->toBe(2)
        ->and(DB::table('relationships')->whereNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(2)
        ->and(DB::table('findings')->whereNull('deleted_at')->count())->toBe(0);
    $s->analyst->post(IM1.'/records/RL-001/restore')->assertConflict();
    $s->viewer->post(IM1.'/records/FD-001/restore')->assertForbidden();
    $s->analyst->post(IM1.'/records/ZZ-001/restore')->assertNotFound();
});

it('refuses to restore an Observation whose key has been taken since', function (): void {
    [$s] = importedScene();
    $s->analyst->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertOk();
    $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post(IM1.'/records/HO-001/restore')->assertConflict();
});

it('does not tombstone records an Import only matched', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9')]), JSON_THROW_ON_ERROR))->assertCreated();

    $s->viewer->get(IM1.'/rollback-preview')->assertJsonPath('total', 1);
    $s->analyst->post(IM1.'/rollback', ['confirm' => 'IM-001'])->assertOk();

    expect(DB::table('observations')->whereNull('deleted_at')->pluck('name')->all())->toBe(['fs-01']);
});

it('withdraws the Citations a matched Finding gained and leaves its own', function (): void {
    $s = ObservationScene::make();
    $e1 = ObservationScene::evidence('EV-001');
    $e2 = ObservationScene::evidence('EV-002');
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([['type' => 'finding', 'id' => 'f', 'statement' => 'Same finding', 'citations' => [['target' => 'EV-001', 'sha256' => $e1->sha256]]]]), JSON_THROW_ON_ERROR))->assertCreated();
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([['type' => 'finding', 'id' => 'g', 'statement' => 'same   FINDING', 'citations' => [['target' => 'EV-001', 'sha256' => $e1->sha256], ['target' => 'EV-002', 'sha256' => $e2->sha256]]]], 'later'), JSON_THROW_ON_ERROR))
        ->assertCreated()->assertJsonPath('batch.matched', 1);
    expect(DB::table('citations')->whereNull('deleted_at')->count())->toBe(2);

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-002/rollback', ['confirm' => 'IM-002'])->assertOk();

    expect(DB::table('findings')->whereNull('deleted_at')->count())->toBe(1)
        ->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(1);
});
