<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

it('cites registered Evidence with a Stance, locator and excerpt and withdraws it by version', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence();

    $created = $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", [
        'evidence' => 'EV-001', 'stance' => 'refutes', 'locator' => 'lines 2-4', 'excerpt' => 'host is a printer',
    ])->assertCreated()->assertJsonPath('stance', 'refutes')->assertJsonPath('locator', 'lines 2-4')
        ->assertJsonPath('evidence', 'EV-001')->assertJsonPath('cited_by', 'analyst')->assertJsonPath('version', 1);
    $id = Json::string($created, 'id');

    $s->get("observations/{$host}")->assertJsonCount(1, 'citations')->assertJsonPath('citations.0.excerpt', 'host is a printer');

    $s->analyst->delete("/api/incidents/INC-0001/observations/{$host}/citations/{$id}")->assertUnprocessable();
    $s->analyst->delete("/api/incidents/INC-0001/observations/{$host}/citations/{$id}?version=9")->assertConflict()->assertJsonPath('current.id', $id);
    $s->analyst->delete("/api/incidents/INC-0001/observations/{$host}/citations/{$id}?version=1")->assertNoContent();
    $s->get("observations/{$host}")->assertJsonCount(0, 'citations');
    $s->analyst->delete("/api/incidents/INC-0001/observations/{$host}/citations/{$id}?version=2")->assertNotFound();
    expect(DB::table('citations')->count())->toBe(1);
});

it('defaults the Stance to supports and finds Evidence by hash when given', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $evidence = ObservationScene::evidence('EV-007');

    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", ['evidence' => 'EV-001', 'sha256' => $evidence->sha256])
        ->assertCreated()->assertJsonPath('stance', 'supports')->assertJsonPath('evidence', 'EV-007');
    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", ['evidence' => 'EV-007', 'sha256' => hash('sha256', 'other')])->assertUnprocessable();
});

it('refuses Evidence that is pending, failed or in another Incident', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence('EV-001', EvidenceStatus::Pending);
    ObservationScene::evidence('EV-002', EvidenceStatus::Failed);

    foreach (['EV-001', 'EV-002', 'EV-009'] as $code) {
        $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", ['evidence' => $code])->assertUnprocessable()->assertJsonValidationErrors('evidence');
    }
    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", ['evidence' => 'nope'])->assertUnprocessable();
    expect(DB::table('citations')->count())->toBe(0);
});

it('lets Analysts and Agents cite, not Viewers or outsiders', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence();
    $url = "/api/incidents/INC-0001/observations/{$host}/citations";

    $s->viewer->post($url, ['evidence' => 'EV-001'])->assertForbidden();
    $s->outsider->post($url, ['evidence' => 'EV-001'])->assertNotFound();
    $s->agent->post($url, ['evidence' => 'EV-001'])->assertCreated()->assertJsonPath('cited_by', 'agent:triage-bot');
});

it('shows only the code of Restricted Evidence to members not named on it, in the Citation and its history', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", ['evidence' => 'EV-001', 'locator' => 'line 9', 'excerpt' => 'secret quote'])->assertCreated();
    $s->lead->put('/api/incidents/INC-0001/evidence/EV-001/restriction', ['named_members' => ['lead']])->assertOk();

    $s->viewer->get("/api/incidents/INC-0001/observations/{$host}")->assertOk()
        ->assertJsonPath('citations.0.evidence', 'EV-001')->assertJsonPath('citations.0.restricted', true)
        ->assertJsonPath('citations.0.evidence_title', '')->assertJsonPath('citations.0.locator', '')->assertJsonPath('citations.0.excerpt', '');
    $s->lead->get("/api/incidents/INC-0001/observations/{$host}")
        ->assertJsonPath('citations.0.restricted', false)->assertJsonPath('citations.0.excerpt', 'secret quote');

    $quoted = static fn (array $entries): bool => str_contains(json_encode($entries, JSON_THROW_ON_ERROR), 'secret quote');
    expect($quoted(Json::rows($s->viewer->get("/api/incidents/INC-0001/observations/{$host}/history"), 'entries')))->toBeFalse()
        ->and($quoted(Json::rows($s->lead->get("/api/incidents/INC-0001/observations/{$host}/history"), 'entries')))->toBeTrue()
        ->and(str_contains($s->viewer->get('/api/incidents/INC-0001/audit')->getContent() ?: '', 'secret quote'))->toBeFalse();
});
