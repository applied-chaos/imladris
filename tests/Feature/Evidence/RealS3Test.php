<?php

declare(strict_types=1);

use App\Evidence\Evidence;
use App\Jobs\PurgeIncident;
use App\Models\Principal;
use App\Retention\IncidentTombstone;
use App\Retention\RetentionPeriod;
use Aws\S3\S3Client;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Api;

/*
 * Opt-in run against a real S3-compatible store (MinIO, SeaweedFS, S3). Skipped unless S3_TEST_ENDPOINT is set:
 *   S3_TEST_ENDPOINT=http://127.0.0.1:58333 S3_TEST_KEY=... S3_TEST_SECRET=... S3_TEST_BUCKET=... make s3-check
 */

function realS3(): void
{
    $env = static fn (string $name, string $default): string => is_string($v = getenv($name)) && $v !== '' ? $v : $default;
    $settings = [
        'driver' => 's3',
        'key' => $env('S3_TEST_KEY', 'imladris'),
        'secret' => $env('S3_TEST_SECRET', 'imladris-secret'),
        'region' => $env('S3_TEST_REGION', 'us-east-1'),
        'bucket' => $env('S3_TEST_BUCKET', 'imladris-test'),
        'endpoint' => $env('S3_TEST_ENDPOINT', ''),
        'use_path_style_endpoint' => true,
        'throw' => true,
    ];
    config(['filesystems.disks.evidence_real' => $settings, 'evidence.disk' => 'evidence_real', 'broadcasting.default' => 'null', 'queue.default' => 'sync']);

    $client = new S3Client([
        'version' => 'latest', 'region' => $settings['region'], 'endpoint' => $settings['endpoint'], 'use_path_style_endpoint' => true,
        'credentials' => ['key' => $settings['key'], 'secret' => $settings['secret']],
    ]);
    if (! $client->doesBucketExistV2($settings['bucket'])) {
        $client->createBucket(['Bucket' => $settings['bucket']]);
    }
}

it('uploads inline and by presigned multipart against a real S3-compatible store', function (): void {
    realS3();
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    $lead->post('/api/incidents', ['title' => 'Finance intrusion'])->assertCreated();
    config(['evidence.inline_threshold_bytes' => 1024 * 1024, 'evidence.multipart.part_bytes' => 5 * 1024 * 1024]);

    $small = str_repeat("small line\n", 100);
    $lead->postFile('/api/incidents/INC-0001/evidence', [
        ...evidenceMeta(), 'file' => UploadedFile::fake()->createWithContent('small.log', $small),
    ])->assertCreated()->assertJsonPath('status', 'registered');
    $lead->get('/api/incidents/INC-0001/evidence/EV-001/content')->assertOk();

    $big = random_bytes(11 * 1024 * 1024);
    $begun = $lead->post('/api/incidents/INC-0001/evidence/uploads', [
        ...evidenceMeta(), 'filename' => 'disk.img', 'size_bytes' => strlen($big), 'sha256' => hash('sha256', $big),
    ])->assertCreated();
    $parts = [];
    foreach ((array) $begun->json('parts') as $part) {
        assert(is_array($part) && is_int($part['number']) && is_string($part['url']));
        $put = Http::withBody(substr($big, ($part['number'] - 1) * 5 * 1024 * 1024, 5 * 1024 * 1024), 'application/octet-stream')->put($part['url']);
        expect($put->successful())->toBeTrue();
        $parts[] = ['number' => $part['number'], 'etag' => (string) $put->header('ETag')];
    }

    $lead->post('/api/incidents/INC-0001/evidence/EV-002/complete', ['parts' => $parts])->assertAccepted();

    expect(Evidence::query()->where('code', 'EV-002')->firstOrFail()->status->value)->toBe('registered')
        ->and(count($parts))->toBe(3);
    $lead->post('/api/incidents/INC-0001/evidence/EV-002/verify')->assertOk()->assertJsonPath('status', 'queued');
    $custody = Api::rows($lead->get('/api/incidents/INC-0001/evidence/EV-002/custody'));
    expect(array_column($custody, 'action'))->toBe(['collected', 'verified'])
        ->and($custody[1]['hash_verified'])->toBeTrue();
    expect(hash('sha256', $lead->get('/api/incidents/INC-0001/evidence/EV-002/content')->assertOk()->streamedContent()))->toBe(hash('sha256', $big));
})->skip(fn (): bool => ! is_string(getenv('S3_TEST_ENDPOINT')) || getenv('S3_TEST_ENDPOINT') === '', 'S3_TEST_ENDPOINT is not set');

it('purges an Incident and deletes its stored objects from a real S3-compatible store', function (): void {
    realS3();
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    $admin = Principal::factory()->admin()->create(['username' => 'root']);
    $lead->post('/api/incidents', ['title' => 'Finance intrusion'])->assertCreated();
    $lead->postFile('/api/incidents/INC-0001/evidence', [
        ...evidenceMeta(), 'file' => UploadedFile::fake()->createWithContent('small.log', str_repeat("line\n", 50)),
    ])->assertCreated();
    $key = Evidence::query()->where('code', 'EV-001')->firstOrFail()->storage_key;
    $disk = Storage::disk('evidence_real');
    expect($disk->exists($key))->toBeTrue();

    $version = $lead->get('/api/incidents/INC-0001')->json('version');
    $lead->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();
    RetentionPeriod::query()->update(['expires_at' => Date::now()->subDay()]);
    app()->call([new PurgeIncident('INC-0001', $admin->id), 'handle']);

    expect($disk->exists($key))->toBeFalse()
        ->and(IncidentTombstone::query()->where('code', 'INC-0001')->firstOrFail()->blobs_removed_at)->not->toBeNull();
})->skip(fn (): bool => ! is_string(getenv('S3_TEST_ENDPOINT')) || getenv('S3_TEST_ENDPOINT') === '', 'S3_TEST_ENDPOINT is not set');
