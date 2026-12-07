<?php

declare(strict_types=1);

// Helpers more than one test file uses: paratest loads each file in only one worker.

use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Api;

const LOG = "line1\nline2\nline3\n";

/** @return array{analyst: Api, viewer: Api} */
function evidenceScene(): array
{
    config(['evidence.disk' => 'evidence', 'broadcasting.default' => 'null']);
    Storage::fake('evidence');
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    Principal::factory()->create(['username' => 'ann']);
    Principal::factory()->create(['username' => 'vic']);
    $lead->post('/api/incidents', ['title' => 'Finance intrusion'])->assertCreated();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'analyst'])->assertCreated();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'vic', 'role' => 'viewer'])->assertCreated();

    return [
        'analyst' => Api::as(Principal::query()->where('username', 'ann')->firstOrFail()),
        'viewer' => Api::as(Principal::query()->where('username', 'vic')->firstOrFail()),
    ];
}

/** @return array<string, mixed> */
function evidenceMeta(): array
{
    return [
        'title' => 'VPN authentication log',
        'type' => 'log_extract',
        'source_system' => 'fw-edge-02',
        'collection_method' => 'Exported from the console',
        'collected_at' => '2026-11-29T01:12:00Z',
    ];
}

/** @return array{api: Api, id: string} */
function issueAgent(Api $by, string $code = 'INC-0001', string $agent = 'agent:triage-bot', int $hours = 48): array
{
    $response = $by->post("/api/incidents/{$code}/agent-tokens", [
        'agent' => $agent,
        'expires_at' => Date::now()->addHours($hours)->toIso8601String(),
    ])->assertCreated();
    $token = $response->json('token');
    assert(is_string($token));
    $id = $response->json('id');
    assert(is_string($id));

    return ['api' => Api::bearer($token), 'id' => $id];
}
