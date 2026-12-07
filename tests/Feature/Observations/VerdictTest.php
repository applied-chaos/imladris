<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const VERDICTS = '/api/incidents/INC-0001/verdicts';

/** @return array{0: ObservationScene, 1: string} a scene with an IP Address and EV-001 */
function suspectIp(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();

    return [$s, $s->record('ip_address', ['address' => '203.0.113.9'])];
}

it('records a Verdict on an Observation with Confidence and Citations', function (): void {
    [$s, $ip] = suspectIp();

    $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", [
        'verdict' => 'malicious', 'confidence' => 85, 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 9']],
    ])->assertCreated()
        ->assertJsonPath('code', 'VD-001')->assertJsonPath('observation', $ip)->assertJsonPath('observation_name', '203.0.113.9')
        ->assertJsonPath('verdict', 'malicious')->assertJsonPath('confidence_label', 'high')
        ->assertJsonPath('review_state', 'accepted')->assertJsonPath('created_by', 'analyst')->assertJsonPath('created_by_agent', false)
        ->assertJsonPath('citations.0.evidence', 'EV-001');

    $s->get('verdicts/VD-001')->assertOk()->assertJsonPath('verdict', 'malicious');
});

it('needs a supporting Citation of registered Evidence', function (): void {
    [$s, $ip] = suspectIp();
    $url = "/api/incidents/INC-0001/observations/{$ip}/verdicts";

    $s->analyst->post($url, ['verdict' => 'malicious'])->assertUnprocessable()->assertJsonValidationErrors('citations');
    $s->analyst->post($url, ['verdict' => 'malicious', 'citations' => []])->assertUnprocessable();
    $s->analyst->post($url, ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001', 'stance' => 'refutes']]])->assertUnprocessable()->assertJsonValidationErrors('citations');
    $s->analyst->post($url, ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-050']]])->assertUnprocessable()->assertJsonValidationErrors('citations.0.evidence');
    $s->analyst->post($url, ['verdict' => 'evil', 'citations' => [['evidence' => 'EV-001']]])->assertUnprocessable()->assertJsonValidationErrors('verdict');
    $s->analyst->post('/api/incidents/INC-0001/observations/HO-099/verdicts', ['verdict' => 'benign', 'citations' => [['evidence' => 'EV-001']]])->assertNotFound();
    expect(DB::table('verdicts')->count())->toBe(0);
});

it('starts an Agent Verdict proposed', function (): void {
    [$s, $ip] = suspectIp();

    $s->agent->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", ['verdict' => 'suspicious', 'citations' => [['evidence' => 'EV-001']]])
        ->assertCreated()->assertJsonPath('review_state', 'proposed')->assertJsonPath('created_by_agent', true);
});

it('lists and filters Verdicts', function (): void {
    [$s, $ip] = suspectIp();
    $host = $s->record('host', ['name' => 'fs-01']);
    $cite = [['evidence' => 'EV-001']];
    $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => $cite])->assertCreated();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/verdicts", ['verdict' => 'benign', 'citations' => $cite])->assertCreated();
    $s->agent->post("/api/incidents/INC-0001/observations/{$host}/verdicts", ['verdict' => 'unknown', 'citations' => $cite])->assertCreated();

    expect(Json::column($s->get('verdicts')->assertOk(), 'code'))->toBe(['VD-001', 'VD-002', 'VD-003'])
        ->and(Json::column($s->get("verdicts?observation={$host}"), 'code'))->toBe(['VD-002', 'VD-003'])
        ->and(Json::column($s->get('verdicts?verdict=malicious'), 'code'))->toBe(['VD-001'])
        ->and(Json::column($s->get('verdicts?review_state=proposed'), 'code'))->toBe(['VD-003']);
    $s->get('verdicts?verdict=evil')->assertUnprocessable();
});

it('cites a Verdict and keeps its last supporting Citation', function (): void {
    [$s, $ip] = suspectIp();
    $first = $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $firstId = Json::string($first, 'citations.0.id');

    $s->analyst->delete(VERDICTS."/VD-001/citations/{$firstId}?version=1")->assertConflict();
    $refutes = $s->analyst->post(VERDICTS.'/VD-001/citations', ['evidence' => 'EV-001', 'stance' => 'refutes'])->assertCreated();
    $s->analyst->delete(VERDICTS.'/VD-001/citations/'.Json::string($refutes, 'id').'?version=1')->assertNoContent();
    $s->analyst->post(VERDICTS.'/VD-001/citations', ['evidence' => 'EV-001', 'locator' => 'second'])->assertCreated();
    $s->analyst->delete(VERDICTS."/VD-001/citations/{$firstId}?version=3")->assertConflict()->assertJsonPath('current.id', $firstId);
    $s->analyst->delete(VERDICTS."/VD-001/citations/{$firstId}")->assertUnprocessable();
    $s->analyst->delete(VERDICTS."/VD-001/citations/{$firstId}?version=1")->assertNoContent();
    $s->get('verdicts/VD-001')->assertJsonCount(1, 'citations');
});

it('withdraws a Verdict by version with its Citations and keeps it in the audit log', function (): void {
    [$s, $ip] = suspectIp();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $s->analyst->delete(VERDICTS.'/VD-001?version=3')->assertConflict()->assertJsonPath('current.code', 'VD-001');
    $s->analyst->delete(VERDICTS.'/VD-001?version=1')->assertNoContent();
    $s->get('verdicts/VD-001')->assertNotFound();
    $s->get('verdicts')->assertJsonCount(0);
    expect(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('audit_log')->where('entity_type', 'verdicts')->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'deleted']);
});

it('is for Analysts and Agents to write, members to read', function (): void {
    [$s, $ip] = suspectIp();
    $url = "/api/incidents/INC-0001/observations/{$ip}/verdicts";
    $body = ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]];

    $s->viewer->post($url, $body)->assertForbidden();
    $s->outsider->post($url, $body)->assertNotFound();
    $s->analyst->post($url, $body)->assertCreated();
    $s->viewer->get(VERDICTS)->assertOk()->assertJsonCount(1);
    $s->viewer->delete(VERDICTS.'/VD-001?version=1')->assertForbidden();
    $s->outsider->get(VERDICTS)->assertNotFound();
});

it('shows a Verdict in the Observation history', function (): void {
    [$s, $ip] = suspectIp();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $nouns = Json::column($s->get("observations/{$ip}/history"), 'subject', 'entries');
    expect($nouns)->toContain('Verdict VD-001');
});
