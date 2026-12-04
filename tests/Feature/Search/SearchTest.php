<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const SEARCH = '/api/incidents/INC-0001/search';

/** @return array{0: ObservationScene, 1: string, 2: string} */
function searchScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $d = $s->record('domain_name', ['name' => 'evil.example']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    $s->analyst->post('/api/incidents/INC-0001/relationships', ['type' => 'resolves-to', 'source' => $d, 'target' => $ip])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Beacon to evil domain'])->assertCreated();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    return [$s, $d, $ip];
}

function restrictEvidence(string $code, string $to): void
{
    $principal = DB::table('principals')->where('username', $to)->value('id');
    DB::table('evidence_named_members')->insert([
        'id' => (string) Str::uuid(), 'incident_id' => DB::table('incidents')->value('id'),
        'evidence_id' => DB::table('evidence')->where('code', $code)->value('id'),
        'principal_id' => $principal, 'version' => 1, 'author_id' => $principal, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('finds Observations and claims by their words', function (): void {
    [$s, $d] = searchScene();

    $hits = Json::rows($s->viewer->get(SEARCH.'?q=EVIL'), 'hits');
    expect(array_map(static fn (array $h): string => (is_string($h['kind']) ? $h['kind'] : '').':'.(is_string($h['code']) ? $h['code'] : ''), $hits))->toBe([
        "observation:{$d}", 'finding:FD-001',
    ]);
    expect($hits[0]['path'])->toBe("/incidents/INC-0001/observations/{$d}");

    expect(Json::column($s->viewer->get(SEARCH.'?q=resolves'), 'kind', 'hits'))->toBe(['relationship']);
    expect(Json::column($s->viewer->get(SEARCH.'?q=VD-001'), 'kind', 'hits'))->toBe(['verdict']);
    expect(Json::column($s->viewer->get(SEARCH.'?q=203.0.113'), 'kind', 'hits'))->toBe(['observation']);
});

it('answers nothing for a blank query and treats wildcards literally', function (): void {
    [$s] = searchScene();

    $s->viewer->get(SEARCH.'?q=%20')->assertOk()->assertExactJson(['hits' => []]);
    $s->viewer->get(SEARCH)->assertOk()->assertExactJson(['hits' => []]);
    $s->viewer->get(SEARCH.'?q=%25')->assertOk()->assertExactJson(['hits' => []]);
});

it('stays inside the Incident, leaves out withdrawn records and needs membership', function (): void {
    [$s, $d] = searchScene();
    $s->outsider->get(SEARCH.'?q=evil')->assertNotFound();

    $s->analyst->delete('/api/incidents/INC-0001/findings/FD-001?version=1')->assertNoContent();
    expect(Json::column($s->viewer->get(SEARCH.'?q=evil'), 'code', 'hits'))->toBe([$d]);
});

it('matches Evidence by title and hash prefix for members who may see it', function (): void {
    [$s] = searchScene();
    $sha = DB::table('evidence')->where('code', 'EV-001')->value('sha256');
    assert(is_string($sha));

    $s->viewer->get(SEARCH.'?q=Log')->assertJsonPath('hits.0.title', 'Log EV-001');
    expect(Json::column($s->viewer->get(SEARCH.'?q='.substr($sha, 0, 8)), 'code', 'hits'))->toBe(['EV-001']);
    expect(Json::column($s->viewer->get(SEARCH.'?q='.substr($sha, 2, 8)), 'code', 'hits'))->toBe([]);
});

it('does not let Restricted Evidence leak through its title or hash', function (): void {
    [$s] = searchScene();
    $sha = DB::table('evidence')->where('code', 'EV-001')->value('sha256');
    assert(is_string($sha));
    restrictEvidence('EV-001', 'analyst');

    expect(Json::column($s->viewer->get(SEARCH.'?q=Log'), 'code', 'hits'))->toBe([]);
    expect(Json::column($s->viewer->get(SEARCH.'?q='.substr($sha, 0, 8)), 'code', 'hits'))->toBe([]);

    $byCode = $s->viewer->get(SEARCH.'?q=EV-001')->assertOk();
    $byCode->assertJsonPath('hits.0.code', 'EV-001')->assertJsonPath('hits.0.title', null);

    $s->analyst->get(SEARCH.'?q=Log')->assertJsonPath('hits.0.title', 'Log EV-001');
});

it('caps each kind at eight hits', function (): void {
    $s = ObservationScene::make();
    foreach (range(1, 10) as $i) {
        $s->record('domain_name', ['name' => "host{$i}.example"]);
    }

    expect(Json::rows($s->viewer->get(SEARCH.'?q=host'), 'hits'))->toHaveCount(8);
});
