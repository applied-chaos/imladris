<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;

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

/**
 * @param  array<string, mixed>  $extra
 * @return TestResponse<Response>
 */
function uploadWith(Api $api, string $body, array $extra = []): TestResponse
{
    $data = evidenceMeta();
    foreach ($extra as $key => $value) {
        $data[$key] = $value;
    }
    $data['file'] = UploadedFile::fake()->createWithContent('f.log', $body);

    return $api->postFile('/api/incidents/INC-0001/evidence', $data);
}

const LOG = "line1\nline2\nline3\n";

it('tells the client to upload inline up to the threshold and by multipart above it', function (): void {
    ['analyst' => $analyst] = evidenceScene();
    config(['evidence.inline_threshold_bytes' => 100]);

    $analyst->get('/api/evidence/upload-policy?size_bytes=100')->assertOk()
        ->assertJson(['path' => 'inline', 'threshold_bytes' => 100]);
    $analyst->get('/api/evidence/upload-policy?size_bytes=101')->assertOk()
        ->assertJson(['path' => 'multipart', 'threshold_bytes' => 100]);
    $analyst->get('/api/evidence/upload-policy')->assertUnprocessable();
});

it('has the default threshold of 64 MB', function (): void {
    expect(config('evidence.inline_threshold_bytes'))->toBe(64 * 1024 * 1024);
});

it('hashes an inline upload, registers it at once and records custody', function (): void {
    ['analyst' => $analyst] = evidenceScene();
    $file = UploadedFile::fake()->createWithContent('vpn.log', LOG);

    $created = $analyst->postFile('/api/incidents/INC-0001/evidence', [...evidenceMeta(), 'file' => $file])->assertCreated();

    $created->assertJson([
        'code' => 'EV-001',
        'status' => 'registered',
        'sha256' => hash('sha256', LOG),
        'size_bytes' => strlen(LOG),
        'filename' => 'vpn.log',
        'collected_by' => 'ann',
        'custody_entries' => 1,
    ]);
    $custody = Api::rows($analyst->get('/api/incidents/INC-0001/evidence/EV-001/custody')->assertOk());
    expect($custody)->toHaveCount(1)
        ->and($custody[0])->toMatchArray(['number' => 1, 'action' => 'collected', 'by' => 'ann', 'hash_verified' => true]);
});

it('adds the uploader\'s custody note to the collected entry', function (): void {
    ['analyst' => $analyst] = evidenceScene();

    uploadWith($analyst, LOG, ['custody_note' => 'Looked up under PAP GREEN.'])->assertCreated();

    $custody = Api::rows($analyst->get('/api/incidents/INC-0001/evidence/EV-001/custody')->assertOk());
    expect($custody[0]['detail'])->toBe('Collected from fw-edge-02. Looked up under PAP GREEN.');
});

it('rejects an inline upload whose declared hash differs, and one above the threshold', function (): void {
    ['analyst' => $analyst] = evidenceScene();
    $file = UploadedFile::fake()->createWithContent('vpn.log', LOG);

    $analyst->postFile('/api/incidents/INC-0001/evidence', [...evidenceMeta(), 'sha256' => str_repeat('a', 64), 'file' => $file])
        ->assertUnprocessable();

    config(['evidence.inline_threshold_bytes' => 5]);
    $analyst->postFile('/api/incidents/INC-0001/evidence', [...evidenceMeta(), 'file' => $file])->assertUnprocessable();
    expect(Api::rows($analyst->get('/api/incidents/INC-0001/evidence')))->toBe([]);
});

it('lets analysts upload but not viewers, and hides the Incident from outsiders', function (): void {
    ['viewer' => $viewer] = evidenceScene();
    $file = UploadedFile::fake()->createWithContent('vpn.log', LOG);
    $viewer->postFile('/api/incidents/INC-0001/evidence', [...evidenceMeta(), 'file' => $file])->assertForbidden();

    $outsider = Api::as(Principal::factory()->create(['username' => 'out']));
    $outsider->get('/api/incidents/INC-0001/evidence')->assertNotFound();
});

it('numbers Evidence per Incident without gaps, newest first, and links supersession', function (): void {
    ['analyst' => $analyst] = evidenceScene();
    uploadWith($analyst, 'one')->assertCreated();
    uploadWith($analyst, 'two', ['supersedes' => 'EV-001'])->assertCreated()->assertJson(['code' => 'EV-002', 'supersedes' => 'EV-001']);
    uploadWith($analyst, 'three', ['supersedes' => 'EV-009'])->assertUnprocessable();

    $list = Api::rows($analyst->get('/api/incidents/INC-0001/evidence')->assertOk());
    expect(array_column($list, 'code'))->toBe(['EV-002', 'EV-001'])
        ->and($analyst->get('/api/incidents/INC-0001/evidence/EV-001')->json('superseded_by'))->toBe(['EV-002']);
});
