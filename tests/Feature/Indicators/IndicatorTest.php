<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use App\Indicators\Indicator;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\IndicatorScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const INDICATORS = IndicatorScene::BASE;
const INDICATOR_REVIEW = '/api/incidents/INC-0001/review';

/**
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function postIndicator(ObservationScene $s, array $body): TestResponse
{
    return $s->analyst->post(INDICATORS, ['name' => 'x', ...$body]);
}

it('records an Indicator with links, canonical pattern and gap-free codes', function (): void {
    $s = ObservationScene::make();
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    $actor = $s->record('threat_actor', ['name' => 'APT-X']);
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    $created = $s->analyst->post(INDICATORS, [
        'name' => 'C2 address', 'pattern_type' => 'stix', 'pattern' => "[ ipv4-addr:value   =  '203.0.113.9' ]",
        'indicator_types' => ['malicious-activity', 'malicious-activity'], 'kill_chain_phases' => ['command-and-control'], 'confidence' => 60,
        'valid_from' => '2026-12-01T00:00:00Z', 'valid_until' => '2999-01-01T00:00:00Z',
        'links' => [['relation' => 'based-on', 'code' => $ip], ['relation' => 'indicates', 'code' => $actor], ['relation' => 'indicates', 'code' => 'T1566']],
    ])->assertCreated();
    $created->assertJsonPath('indicator.code', 'IN-001')->assertJsonPath('indicator.pattern', IndicatorScene::PATTERN)->assertJsonPath('indicator.pattern_version', '2.1')
        ->assertJsonPath('indicator.indicator_types', ['malicious-activity'])->assertJsonPath('indicator.kill_chain_phases', ['command-and-control'])
        ->assertJsonPath('indicator.expired', false)->assertJsonPath('indicator.review_state', 'accepted')->assertJsonPath('indicator.support', 'unsupported')
        ->assertJsonPath('indicator.links.0.code', $ip)->assertJsonPath('indicator.links.0.relation', 'based-on')->assertJsonPath('indicator.links.2.code', 'T1566')
        ->assertJsonPath('indicator.links.2.reference', true)->assertJsonPath('indicator.tlp_inherited', true)->assertJsonPath('indicator.valid_from', '2026-12-01T00:00:00Z');
    expect(IndicatorScene::indicator($s, ['name' => 'Second', 'pattern_type' => 'sigma', 'pattern' => 'title: x']))->toBe('IN-002');

    $s->viewer->get(INDICATORS.'/IN-001')->assertOk()->assertJsonPath('indicator.name', 'C2 address')->assertJsonPath('citations', []);
});

it('lists with filters, expiry derivation and counts', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s, ['valid_from' => '2020-01-01T00:00:00Z', 'valid_until' => '2020-02-01T00:00:00Z']);
    IndicatorScene::indicator($s, ['name' => 'Rule', 'pattern_type' => 'yara', 'pattern' => 'rule x { condition: true }']);

    $all = $s->viewer->get(INDICATORS)->assertOk();
    expect(Json::column($all, 'code', 'items'))->toBe(['IN-001', 'IN-002'])->and($all->json('counts'))->toBe(['all' => 2, 'current' => 1, 'expired' => 1])
        ->and($all->json('items.*.expired'))->toBe([true, false]);
    expect(Json::column($s->viewer->get(INDICATORS.'?valid=expired'), 'code', 'items'))->toBe(['IN-001']);
    expect(Json::column($s->viewer->get(INDICATORS.'?valid=current'), 'code', 'items'))->toBe(['IN-002']);
    expect(Json::column($s->viewer->get(INDICATORS.'?pattern_type=yara'), 'code', 'items'))->toBe(['IN-002']);
    $s->viewer->get(INDICATORS.'?pattern_type=nope')->assertUnprocessable();
});

it('enforces roles, Incident membership and Agent proposals', function (): void {
    $s = ObservationScene::make();
    $s->viewer->post(INDICATORS, ['name' => 'x', 'pattern_type' => 'stix', 'pattern' => IndicatorScene::PATTERN])->assertForbidden();
    $s->outsider->get(INDICATORS)->assertNotFound();
    $s->outsider->post(INDICATORS, ['name' => 'x', 'pattern_type' => 'stix', 'pattern' => IndicatorScene::PATTERN])->assertNotFound();

    $code = IndicatorScene::indicator($s, [], $s->agent);
    $s->viewer->get(INDICATORS."/{$code}")->assertJsonPath('indicator.review_state', 'proposed')->assertJsonPath('indicator.author', 'agent:triage-bot');
    $s->viewer->patch(INDICATORS."/{$code}", ['version' => 1, 'name' => 'y'])->assertForbidden();
    $s->viewer->delete(INDICATORS."/{$code}?version=1")->assertForbidden();
});

it('validates patterns by type with the parser message and column', function (): void {
    $s = ObservationScene::make();

    $bad = postIndicator($s, ['pattern_type' => 'stix', 'pattern' => '[ipv4-addr:value = ]'])->assertUnprocessable()->assertJsonValidationErrors('pattern');
    expect(Json::string($bad, 'errors.pattern.0'))->toContain('column');
    postIndicator($s, ['pattern_type' => 'pcre', 'pattern' => '/(unclosed/'])->assertUnprocessable()->assertJsonValidationErrors('pattern');
    postIndicator($s, ['pattern_type' => 'pcre', 'pattern' => '/evil\.exe$/i'])->assertCreated()->assertJsonPath('indicator.pattern_version', null);
    postIndicator($s, ['pattern_type' => 'yara', 'pattern' => str_repeat('a', 65537)])->assertUnprocessable()->assertJsonValidationErrors('pattern');
    postIndicator($s, ['pattern_type' => 'snort', 'pattern' => "alert tcp \xC3\x28"])->assertUnprocessable()->assertJsonValidationErrors('pattern');
    postIndicator($s, ['pattern_type' => 'snort', 'pattern' => 'alert tcp any any -> any any (msg:"x"; sid:1;)'])->assertCreated();
    postIndicator($s, ['pattern_type' => 'osquery', 'pattern' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('pattern_type');
    postIndicator($s, ['pattern_type' => 'stix'])->assertUnprocessable()->assertJsonValidationErrors('pattern');
});

it('rejects bad input, links of the wrong kind and an inverted validity window', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $base = ['name' => 'x', 'pattern_type' => 'stix', 'pattern' => IndicatorScene::PATTERN];

    $s->analyst->post(INDICATORS, ['pattern_type' => 'stix', 'pattern' => IndicatorScene::PATTERN])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(INDICATORS, [...$base, 'indicator_types' => ['nope']])->assertUnprocessable();
    $s->analyst->post(INDICATORS, [...$base, 'kill_chain_phases' => ['nope']])->assertUnprocessable();
    $s->analyst->post(INDICATORS, [...$base, 'links' => [['relation' => 'indicates', 'code' => $host]]])->assertUnprocessable()->assertJsonValidationErrors('links.0.code');
    $s->analyst->post(INDICATORS, [...$base, 'links' => [['relation' => 'based-on', 'code' => 'HO-099']]])->assertUnprocessable()->assertJsonValidationErrors('links.0.code');
    $s->analyst->post(INDICATORS, [...$base, 'links' => [['relation' => 'based-on', 'code' => 'T9999']]])->assertUnprocessable()->assertJsonValidationErrors('links.0.code');
    $s->analyst->post(INDICATORS, [...$base, 'valid_from' => '2026-12-05T00:00:00Z', 'valid_until' => '2026-12-05T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('valid_until');
    $s->analyst->post(INDICATORS, [...$base, 'citations' => [['evidence' => 'EV-404']]])->assertUnprocessable()->assertJsonValidationErrors('citations.0.evidence');
    expect($s->viewer->get(INDICATORS)->json('counts.all'))->toBe(0);
});

it('holds one live Indicator per canonical pattern and type', function (): void {
    $s = ObservationScene::make();
    IndicatorScene::indicator($s);

    $s->analyst->post(INDICATORS, ['name' => 'dup', 'pattern_type' => 'stix', 'pattern' => "[ipv4-addr:value='203.0.113.9']"])->assertConflict()->assertJsonPath('codes', ['IN-001']);
    IndicatorScene::indicator($s, ['name' => 'Same text, other type', 'pattern_type' => 'sigma', 'pattern' => IndicatorScene::PATTERN]);

    $s->analyst->delete(INDICATORS.'/IN-001?version=1')->assertNoContent();
    expect(IndicatorScene::indicator($s, ['name' => 'again']))->toBe('IN-003');
});

it('refuses to change the pattern or its type and edits the rest, replacing links', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('ip_address', ['address' => '203.0.113.9']);
    $b = $s->record('ip_address', ['address' => '203.0.113.10']);
    $code = IndicatorScene::indicator($s, ['links' => [['relation' => 'based-on', 'code' => $a]], 'valid_from' => '2026-12-01T00:00:00Z']);

    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 1, 'pattern' => "[ipv4-addr:value = '1.1.1.1']"])->assertUnprocessable()->assertJsonValidationErrors('pattern');
    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 1, 'pattern_type' => 'sigma'])->assertUnprocessable()->assertJsonValidationErrors('pattern_type');

    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 1, 'name' => 'Renamed', 'links' => [['relation' => 'based-on', 'code' => $b]], 'valid_until' => '2999-01-01T00:00:00Z', 'confidence' => 30, 'indicator_types' => ['benign']])->assertOk()
        ->assertJsonPath('indicator.name', 'Renamed')->assertJsonCount(1, 'indicator.links')->assertJsonPath('indicator.links.0.code', $b)->assertJsonPath('indicator.version', 2)
        ->assertJsonPath('indicator.indicator_types', ['benign']);
    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 2, 'valid_until' => '2026-11-01T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('valid_until');
    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 2, 'valid_until' => null, 'confidence' => null])->assertOk()->assertJsonPath('indicator.valid_until', null)->assertJsonPath('indicator.confidence', null);
    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 1, 'name' => 'late'])->assertConflict()->assertJsonPath('current.name', 'Renamed')->assertJsonPath('current.version', 3);
    $s->analyst->patch(INDICATORS."/{$code}", ['name' => 'no version'])->assertUnprocessable();
    $s->analyst->delete(INDICATORS."/{$code}?version=1")->assertConflict()->assertJsonPath('current.code', $code);
    $s->analyst->delete(INDICATORS."/{$code}?version=3")->assertNoContent();
    $s->viewer->get(INDICATORS."/{$code}")->assertNotFound();
});

it('cites and uncites Evidence, which supports the Indicator', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    ObservationScene::evidence('EV-002', EvidenceStatus::Pending);
    $code = IndicatorScene::indicator($s);

    $citation = $s->analyst->post(INDICATORS."/{$code}/citations", ['evidence' => 'EV-001', 'locator' => 'line 3'])->assertCreated()->json('id');
    assert(is_string($citation));
    $s->analyst->post(INDICATORS."/{$code}/citations", ['evidence' => 'EV-002'])->assertUnprocessable()->assertJsonValidationErrors('evidence');
    $s->viewer->get(INDICATORS."/{$code}")->assertJsonPath('indicator.support', 'supported')->assertJsonPath('indicator.citation_count', 1);
    $s->viewer->delete(INDICATORS."/{$code}/citations/{$citation}?version=1")->assertForbidden();
    $s->analyst->delete(INDICATORS."/{$code}/citations/{$citation}?version=1")->assertNoContent();
    $s->viewer->get(INDICATORS."/{$code}")->assertJsonPath('indicator.support', 'unsupported');
});

it('needs Support to be accepted in the review queue', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $bare = IndicatorScene::indicator($s, [], $s->agent);
    $cited = IndicatorScene::indicator($s, ['name' => 'Rule', 'pattern_type' => 'sigma', 'pattern' => 'title: x', 'citations' => [['evidence' => 'EV-001']]], $s->agent);

    $queue = $s->viewer->get(INDICATOR_REVIEW.'?kind=indicator')->assertOk();
    expect($queue->json('counts.indicator'))->toBe(2)->and(array_column(Json::rows($queue, 'items'), 'support', 'code'))->toEqual([$bare => 'unsupported', $cited => 'supported']);

    $s->analyst->post(INDICATOR_REVIEW."/{$bare}/accept", ['reason' => 'ok'])->assertConflict()->assertJsonPath('codes', [$bare]);
    $s->analyst->post(INDICATOR_REVIEW."/{$cited}/accept", ['reason' => 'Rule checked'])->assertOk()->assertJsonPath('review_state', 'accepted');
    $s->analyst->post(INDICATOR_REVIEW."/{$bare}/reject", ['reason' => 'No proof'])->assertOk();
});

it('lets a Finding cite an Indicator and refuses delete while cited', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $code = IndicatorScene::indicator($s, ['citations' => [['evidence' => 'EV-001']]]);
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'C2 address identified', 'citations' => [['target' => $code]]])->assertCreated()->assertJsonPath('supported', true);

    $s->viewer->get(INDICATORS."/{$code}")->assertJsonPath('cited_by', ['FD-001']);
    $s->analyst->delete(INDICATORS."/{$code}?version=1")->assertConflict()->assertJsonPath('codes', ['FD-001']);
});

it('holds back an Indicator whose based-on Observation is rejected', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $ip = $s->record('ip_address', ['address' => '203.0.113.9'], $s->agent);
    $code = IndicatorScene::indicator($s, ['links' => [['relation' => 'based-on', 'code' => $ip]], 'citations' => [['evidence' => 'EV-001']]]);
    $s->analyst->post(INDICATOR_REVIEW."/{$ip}/reject", ['reason' => 'wrong'])->assertOk();

    $s->viewer->get(INDICATORS."/{$code}")->assertJsonPath('indicator.support', 'unsupported');
});

it('shows markings and lets a Lead change them', function (): void {
    $s = ObservationScene::make();
    $code = IndicatorScene::indicator($s);
    $s->lead->put("/api/incidents/INC-0001/records/{$code}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk()->assertJsonPath('tlp', 'RED');
    $s->viewer->get(INDICATORS."/{$code}")->assertJsonPath('indicator.tlp', 'RED')->assertJsonPath('indicator.tlp_inherited', false)->assertJsonPath('indicator.pap_inherited', true);
});

it('moves links to the survivor of an Observation Merge, drops duplicates and restores them on reverse', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-01.corp']);
    $moved = IndicatorScene::indicator($s, ['links' => [['relation' => 'based-on', 'code' => $b]]]);
    $both = IndicatorScene::indicator($s, ['name' => 'Both', 'pattern_type' => 'sigma', 'pattern' => 'title: x', 'links' => [['relation' => 'based-on', 'code' => $a], ['relation' => 'based-on', 'code' => $b]]]);

    $merge = Json::string($s->analyst->post("/api/incidents/INC-0001/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'id');
    $s->viewer->get(INDICATORS."/{$moved}")->assertJsonPath('indicator.links.0.code', $a);
    $s->viewer->get(INDICATORS."/{$both}")->assertJsonCount(1, 'indicator.links')->assertJsonPath('indicator.links.0.code', $a);

    $s->analyst->post("/api/incidents/INC-0001/merges/{$merge}/reverse")->assertOk();
    $s->viewer->get(INDICATORS."/{$moved}")->assertJsonPath('indicator.links.0.code', $b);
    expect(Json::column($s->viewer->get(INDICATORS."/{$both}"), 'code', 'indicator.links'))->toEqualCanonicalizing([$a, $b]);
});

it('is read-only on a closed Incident', function (): void {
    $s = ObservationScene::make();
    $code = IndicatorScene::indicator($s);
    $s->lead->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => 1])->assertOk();

    $s->analyst->post(INDICATORS, ['name' => 'x', 'pattern_type' => 'sigma', 'pattern' => 'a'])->assertStatus(423);
    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 1, 'name' => 'y'])->assertStatus(423);
    $s->viewer->get(INDICATORS."/{$code}")->assertOk();
});

it('audits every change with its Author', function (): void {
    $s = ObservationScene::make();
    $code = IndicatorScene::indicator($s);
    $s->analyst->patch(INDICATORS."/{$code}", ['version' => 1, 'name' => 'z'])->assertOk();
    $rows = Json::rows($s->lead->get('/api/incidents/INC-0001/audit'));
    expect(array_values(array_filter($rows, static fn (array $r): bool => ($r['entity_type'] ?? null) === 'indicators')))->toHaveCount(2);
});

it('turns a unique-index loss on insert into a 409', function (): void {
    $s = ObservationScene::make();
    $raced = false;
    Indicator::creating(static function (Indicator $model) use (&$raced): void {
        if ($raced) {
            return;
        }
        $raced = true;
        $rival = $model->replicate();
        $rival->code = 'IN-900';
        Indicator::withoutEvents(static fn (): bool => $rival->save());
    });

    $response = postIndicator($s, ['pattern_type' => 'stix', 'pattern' => IndicatorScene::PATTERN]);

    $response->assertStatus(409)->assertJsonPath('codes', []);
});
