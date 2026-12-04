<?php

declare(strict_types=1);

use App\Evidence\Evidence;
use App\Evidence\VerifyContent;
use App\Jobs\SettleEvidenceUpload;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\FakeMultipartUploads;

const BIG = 'AAAAABBBBBCC';

/**
 * @param  array<string, mixed>  $extra
 * @return array{analyst: Api, viewer: Api, s3: FakeMultipartUploads, begun: array<string, mixed>}
 */
function multipartScene(string $body = BIG, array $extra = []): array
{
    $scene = evidenceScene();
    config(['evidence.inline_threshold_bytes' => 10, 'evidence.multipart.part_bytes' => 5, 'queue.default' => 'sync']);
    $s3 = FakeMultipartUploads::install();
    $begun = $scene['analyst']->post('/api/incidents/INC-0001/evidence/uploads', [
        ...evidenceMeta(), 'filename' => 'disk.img', 'size_bytes' => strlen($body), 'sha256' => hash('sha256', $body), ...$extra,
    ])->assertCreated()->json();
    assert(is_array($begun) && ! array_is_list($begun));
    /** @var array<string, mixed> $begun */

    return [...$scene, 's3' => $s3, 'begun' => $begun];
}

/**
 * @param  TestResponse<Response>  $response
 * @return array<string, mixed>
 */
function jsonObject(TestResponse $response): array
{
    $json = $response->json();
    assert(is_array($json) && ! array_is_list($json));

    /** @var array<string, mixed> $json */
    return $json;
}

/**
 * @param  array<string, mixed>  $begun
 * @return list<array{number: int, url: string}>
 */
function beganParts(array $begun): array
{
    $parts = $begun['parts'];
    assert(is_array($parts) && array_is_list($parts));

    /** @var list<array{number: int, url: string}> $parts */
    return $parts;
}

/**
 * @param  array{analyst: Api, viewer: Api, s3: FakeMultipartUploads, begun: array<string, mixed>}  $scene
 * @return array{parts: list<array{number: int, etag: string}>}
 */
function putAllParts(array $scene, string $body = BIG): array
{
    $uploadId = $scene['begun']['upload_id'];
    assert(is_string($uploadId));
    $parts = [];
    foreach (str_split($body, 5) as $i => $chunk) {
        $parts[] = ['number' => $i + 1, 'etag' => $scene['s3']->put($uploadId, $i + 1, $chunk)];
    }

    return ['parts' => $parts];
}

it('starts a presigned multipart upload and leaves the Evidence pending', function (): void {
    $scene = multipartScene();

    expect($scene['begun']['evidence'])->toMatchArray(['code' => 'EV-001', 'status' => 'pending', 'custody_entries' => 0, 'size_bytes' => 12])
        ->and($scene['begun']['part_bytes'])->toBe(5)
        ->and(array_column(beganParts($scene['begun']), 'number'))->toBe([1, 2, 3])
        ->and(beganParts($scene['begun'])[0]['url'])->toStartWith('https://s3.test/');
    $row = Evidence::query()->firstOrFail();
    expect($row->status->value)->toBe('pending')->and(Evidence::query()->citable()->count())->toBe(0);

    $scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/content')->assertConflict();
    $scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/preview')->assertConflict();
    $scene['viewer']->post('/api/incidents/INC-0001/evidence/EV-001/verify')->assertConflict();
    expect(Api::rows($scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/custody')))->toBe([]);
});

it('registers the Evidence and records custody once the job verifies the hash', function (): void {
    $scene = multipartScene();

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', putAllParts($scene))
        ->assertAccepted()->assertJsonPath('status', 'registered');

    expect(Evidence::query()->citable()->count())->toBe(1);
    $custody = Api::rows($scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/custody'));
    expect($custody)->toHaveCount(1)
        ->and($custody[0])->toMatchArray(['action' => 'collected', 'by' => 'ann', 'hash_verified' => true]);
    expect($scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/content')->assertOk()->streamedContent())->toBe(BIG);
});

it('records the uploader\'s custody note when the job registers a multipart upload', function (): void {
    $scene = multipartScene(extra: ['custody_note' => 'Looked up under PAP GREEN.']);

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', putAllParts($scene))->assertAccepted();

    $custody = Api::rows($scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/custody'));
    expect($custody[0]['detail'])->toBe('Collected from fw-edge-02. Looked up under PAP GREEN. Uploaded directly to storage.');
});

it('leaves the item pending until the queue runs the verification job', function (): void {
    $scene = multipartScene();
    config(['queue.default' => 'redis']);
    Queue::fake();

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', putAllParts($scene))
        ->assertAccepted()->assertJsonPath('status', 'pending');

    Queue::assertPushed(SettleEvidenceUpload::class);
    expect(Evidence::query()->citable()->count())->toBe(0);
});

it('fails the Evidence, uncitable and with a custody note, when the uploaded bytes differ from the declared hash', function (): void {
    $scene = multipartScene(extra: ['sha256' => str_repeat('a', 64)]);

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', putAllParts($scene))->assertAccepted();

    $scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001')->assertJsonPath('status', 'failed');
    $custody = Api::rows($scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/custody'));
    expect($custody)->toHaveCount(1)
        ->and($custody[0])->toMatchArray(['action' => 'verified', 'by' => 'system', 'hash_verified' => false])
        ->and(Evidence::query()->citable()->count())->toBe(0);
    $scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/content')->assertConflict();
});

it('converges when completion or the job runs twice', function (): void {
    $scene = multipartScene();
    $body = putAllParts($scene);

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', $body)->assertAccepted();
    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', $body)->assertOk()->assertJsonPath('status', 'registered');
    (new SettleEvidenceUpload(Evidence::query()->firstOrFail()->id))->handle(app(VerifyContent::class));

    expect(Api::rows($scene['viewer']->get('/api/incidents/INC-0001/evidence/EV-001/custody')))->toHaveCount(1)
        ->and($scene['s3']->completions)->toBe(1);
});

it('keeps a settled upload failed rather than retrying it', function (): void {
    $scene = multipartScene(extra: ['sha256' => str_repeat('a', 64)]);
    $body = putAllParts($scene);
    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', $body)->assertAccepted();

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', $body)->assertConflict();
});

it('refuses multipart for files at or under the threshold, and for viewers', function (): void {
    $scene = multipartScene();
    $payload = [...evidenceMeta(), 'size_bytes' => 10, 'sha256' => str_repeat('a', 64)];

    $scene['analyst']->post('/api/incidents/INC-0001/evidence/uploads', $payload)->assertUnprocessable();
    $scene['viewer']->post('/api/incidents/INC-0001/evidence/uploads', [...$payload, 'size_bytes' => 11])->assertForbidden();
    $scene['viewer']->post('/api/incidents/INC-0001/evidence/EV-001/complete', ['parts' => [['number' => 1, 'etag' => 'x']]])->assertForbidden();
});

it('widens the part size so a huge file stays within 10000 parts', function (): void {
    $scene = evidenceScene();
    config(['evidence.inline_threshold_bytes' => 10, 'evidence.multipart.part_bytes' => 5]);
    FakeMultipartUploads::install();

    $begun = $scene['analyst']->post('/api/incidents/INC-0001/evidence/uploads', [
        ...evidenceMeta(), 'size_bytes' => 100_000, 'sha256' => str_repeat('a', 64),
    ])->assertCreated();

    expect($begun->json('part_bytes'))->toBe(10)
        ->and(count(beganParts(jsonObject($begun))))->toBe(10_000);
});

it('stores each item under its own key on the Evidence disk', function (): void {
    $scene = multipartScene();
    $scene['analyst']->post('/api/incidents/INC-0001/evidence/EV-001/complete', putAllParts($scene));

    expect(Storage::disk('evidence')->exists(Evidence::query()->firstOrFail()->storage_key))->toBeTrue();
});
