<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

/**
 * One record of every handler type, each citing `$evidence`.
 *
 * @param  list<array<string, mixed>>  $evidence
 * @return array<string, mixed>
 */
function citedBundle(array $evidence, string $source): array
{
    return Bundles::make([
        Bundles::host('h1', 'fs-01', ['citations' => $evidence]),
        Bundles::ip('ip1', '203.0.113.9'),
        ['type' => 'relationship', 'id' => 'r1', 'relationship_type' => 'assigned-to', 'source' => 'ip1', 'target' => 'h1', 'citations' => $evidence],
        ['type' => 'verdict', 'id' => 'v1', 'observation' => 'ip1', 'verdict' => 'malicious', 'citations' => $evidence],
        ['type' => 'event', 'id' => 'e1', 'description' => 'Logon', 'time' => '2026-12-04T10:00:00Z', 'kind' => 'authentication', 'citations' => $evidence],
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'uses', 'source' => 'e1', 'reference' => 'T1566', 'citations' => $evidence],
        ['type' => 'clock_skew', 'id' => 's1', 'host' => 'h1', 'offset_seconds' => -60, 'citations' => $evidence],
    ], $source);
}

it('adds the new Citations of a matched record, whatever its type, and withdraws only those on rollback', function (): void {
    $s = ObservationScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();
    $one = ObservationScene::evidence('EV-001');
    $two = ObservationScene::evidence('EV-002');
    $first = [['evidence' => 'EV-001', 'sha256' => $one->sha256]];
    Bundles::push($s->analyst, citedBundle($first, 'first'))->assertCreated()->assertJsonPath('batch.matched', 0);
    $before = DB::table('citations')->whereNull('deleted_at')->count();

    Bundles::push($s->analyst, citedBundle([...$first, ['evidence' => 'EV-002', 'sha256' => $two->sha256, 'locator' => 'line 4']], 'second'))
        ->assertCreated()->assertJsonPath('batch.created', 0)->assertJsonPath('batch.matched', 7);

    $gained = DB::table('citations')->whereNull('deleted_at')->where('evidence_id', $two->id)->get();
    expect($gained)->toHaveCount(6)->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe($before + 6)
        ->and($gained->pluck('claim_type')->unique()->sort()->values()->all())->toBe(['clock_skew', 'event', 'observation', 'reference_link', 'relationship', 'verdict']);

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-002/rollback', ['confirm' => 'IM-002'])->assertOk();
    expect(DB::table('citations')->whereNull('deleted_at')->count())->toBe($before);
});

it('does not add a Citation the matched record already has', function (): void {
    $s = ObservationScene::make();
    $one = ObservationScene::evidence('EV-001');
    $cite = [['evidence' => 'EV-001', 'sha256' => $one->sha256]];
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01', ['citations' => $cite])], 'first'))->assertCreated();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01', ['citations' => $cite])], 'second'))->assertCreated()->assertJsonPath('batch.matched', 1);

    expect(DB::table('citations')->whereNull('deleted_at')->count())->toBe(1);
});

it('refuses a matched record whose new Citation names missing Evidence', function (): void {
    $s = ObservationScene::make();
    $one = ObservationScene::evidence('EV-001');
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01', ['citations' => [['evidence' => 'EV-001', 'sha256' => $one->sha256]]])], 'first'))->assertCreated();

    $response = Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01', ['citations' => [['evidence' => 'EV-009']]])], 'second'))->assertStatus(422);
    expect(Bundles::problems($response))->toContain('record h1')->toContain('EV-009');
});
