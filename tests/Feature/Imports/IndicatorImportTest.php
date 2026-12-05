<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function indicatorBundle(string $sha, string $pattern = "[ipv4-addr:value = '203.0.113.9']", array $extra = [], string $source = 'EDR export'): array
{
    return Bundles::make([
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'Beacon rule written', 'citations' => [['target' => 'i1']]],
        ['type' => 'indicator', 'id' => 'i1', 'name' => 'C2 address', 'pattern_type' => 'stix', 'pattern' => $pattern, 'based_on' => ['ip1'], 'indicates' => ['ta1', 'T1566'], 'indicator_types' => ['malicious-activity'],
            'kill_chain_phases' => ['command-and-control'], 'citations' => [['evidence' => 'EV-001', 'sha256' => $sha]], ...$extra],
        Bundles::ip('ip1', '203.0.113.9'),
        ['type' => 'observation', 'id' => 'ta1', 'data' => ['kind' => 'threat_actor', 'name' => 'HERON-7']],
    ], $source);
}

function indicatorScene(): ObservationScene
{
    $s = ObservationScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    return $s;
}

it('loads an Indicator with links and Citations, and a Finding that cites it', function (): void {
    $s = indicatorScene();
    $sha = ObservationScene::evidence()->sha256;

    Bundles::push($s->analyst, indicatorBundle($sha))->assertCreated()->assertJsonPath('batch.created', 4);

    $s->get('indicators/IN-001')->assertOk()->assertJsonPath('indicator.name', 'C2 address')->assertJsonPath('indicator.support', 'supported')->assertJsonPath('indicator.links.0.code', 'IP-001')
        ->assertJsonPath('indicator.links.2.code', 'T1566')->assertJsonPath('indicator.kill_chain_phases', ['command-and-control'])->assertJsonPath('citations.0.evidence', 'EV-001');
    expect(DB::table('finding_citations')->where('target_type', 'indicator')->count())->toBe(1);
    $s->get('imports/IM-001/records?type=indicator')->assertOk()->assertJsonPath('items.0.code', 'IN-001')->assertJsonPath('items.0.record', 'C2 address');
});

it('matches an existing Indicator on type and canonical pattern, and creates a new one for another pattern', function (): void {
    $s = indicatorScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, indicatorBundle($sha))->assertCreated();

    Bundles::push($s->analyst, indicatorBundle($sha, "[ ipv4-addr:value  = '203.0.113.9' ]", source: 'second'))->assertCreated()->assertJsonPath('batch.created', 0)->assertJsonPath('batch.matched', 4);
    expect(DB::table('indicators')->count())->toBe(1);
    Bundles::push($s->analyst, indicatorBundle($sha, "[ipv4-addr:value = '203.0.113.10']", source: 'third'))->assertCreated()->assertJsonPath('batch.created', 1);
    expect(DB::table('indicators')->count())->toBe(2);
});

it('starts an Agent\'s Indicators proposed and refuses a broken pattern naming the record', function (): void {
    $s = indicatorScene();
    $s->agent->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([['type' => 'indicator', 'id' => 'a1', 'name' => 'Idea', 'pattern_type' => 'sigma', 'pattern' => 'title: x', 'review_state' => 'accepted']], 'agent'), JSON_THROW_ON_ERROR))->assertCreated();
    expect(DB::table('indicators')->value('review_state'))->toBe('proposed');

    $bad = Bundles::make([['type' => 'indicator', 'id' => 'b1', 'name' => 'Bad', 'pattern_type' => 'stix', 'pattern' => '[ipv4-addr:value = ']]);
    expect(Bundles::problems(Bundles::push($s->analyst, $bad)->assertUnprocessable()))->toContain('record b1');
    $unknown = Bundles::make([['type' => 'indicator', 'id' => 'b2', 'name' => 'Bad', 'pattern_type' => 'nope', 'pattern' => 'x']]);
    expect(Bundles::problems(Bundles::push($s->analyst, $unknown)->assertUnprocessable()))->toContain('record b2');
});

it('rolls an Indicator back and restores it after the Observations it needs, and previews others\' Indicators on the Import\'s Observations', function (): void {
    $s = indicatorScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, indicatorBundle($sha))->assertCreated();
    $im = '/api/incidents/INC-0001/imports/IM-001';
    $s->viewer->get("{$im}/rollback-preview")->assertOk()->assertJsonPath('counts.indicator', 1);
    $s->analyst->post("{$im}/rollback", ['confirm' => 'IM-001'])->assertOk();

    expect(DB::table('indicators')->whereNull('deleted_at')->count())->toBe(0)->and(DB::table('indicator_links')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0);
    $s->analyst->post("{$im}/records/IN-001/restore")->assertConflict();
    $s->analyst->post("{$im}/records/IP-001/restore")->assertOk();
    $s->analyst->post("{$im}/records/TA-001/restore")->assertOk();
    $s->analyst->post("{$im}/records/IN-001/restore")->assertOk();
    expect(DB::table('indicators')->whereNull('deleted_at')->count())->toBe(1)->and(DB::table('indicator_links')->whereNull('deleted_at')->count())->toBe(3);
});

it('previews an Indicator by someone else that is based on an Observation the Import created', function (): void {
    $s = indicatorScene();
    Bundles::push($s->analyst, Bundles::make([Bundles::ip('ip1', '203.0.113.9')]))->assertCreated();
    $s->lead->post('/api/incidents/INC-0001/indicators', ['name' => 'Lead rule', 'pattern_type' => 'stix', 'pattern' => "[ipv4-addr:value = '203.0.113.9']", 'links' => [['relation' => 'based-on', 'code' => 'IP-001']]])->assertCreated();

    $s->viewer->get('/api/incidents/INC-0001/imports/IM-001/rollback-preview')->assertOk()->assertJsonPath('dependents.0.claim', 'IN-001')->assertJsonPath('dependents.0.cites', 'IP-001');
});
