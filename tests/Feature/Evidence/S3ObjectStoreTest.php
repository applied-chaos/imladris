<?php

declare(strict_types=1);

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Evidence\ObjectStore;
use App\Evidence\S3ObjectStore;
use App\Incidents\Role;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Api;
use Tests\Support\Evidence;
use Tests\Support\Incidents;
use Tests\Support\Json;

/** Two scratch buckets on the S3 named by EVIDENCE_TEST_S3_ENDPOINT (a test service like PostgreSQL), emptied and removed afterwards. */
function withScratchS3(Closure $test): void
{
    $endpoint = (string) getenv('EVIDENCE_TEST_S3_ENDPOINT');
    $client = new S3Client([
        'version' => 'latest',
        'region' => 'us-east-1',
        'endpoint' => $endpoint,
        'use_path_style_endpoint' => true,
        'credentials' => ['key' => (string) getenv('EVIDENCE_TEST_S3_KEY'), 'secret' => (string) getenv('EVIDENCE_TEST_S3_SECRET')],
    ]);
    $bucket = 'evidence-test-'.bin2hex(random_bytes(4));
    $dropbox = "{$bucket}-in";
    $client->createBucket(['Bucket' => $bucket]);
    $client->createBucket(['Bucket' => $dropbox]);
    try {
        $test($client, $bucket, $dropbox);
    } finally {
        foreach ([$bucket, $dropbox] as $name) {
            $store = new S3ObjectStore($client, $client, $name);
            /** @var list<array{Key: string}> $objects */
            $objects = $client->listObjectsV2(['Bucket' => $name])['Contents'] ?? [];
            foreach ($objects as $object) {
                $store->deleteAllVersions($object['Key']);
            }
            $client->deleteBucket(['Bucket' => $name]);
        }
    }
}

it('uploads in parts to presigned URLs, verifies, stores by digest and shares bytes, against a real S3', function (): void {
    withScratchS3(function (S3Client $client, string $bucket, string $dropbox): void {
        $store = new S3ObjectStore($client, $client, $bucket);
        app()->instance(ObjectStore::class, $store);
        config(['evidence.import_buckets' => [$dropbox], 'evidence.part_size' => 5 * 1024 * 1024]);
        Queue::fake();
        $incident = Incidents::create();
        $api = Api::as(Incidents::holding(Role::Investigator, $incident));
        $bytes = random_bytes(11 * 1024 * 1024);
        $base = "/api/v1/incidents/{$incident->reference}/evidence";

        $registered = $api->post($base, Evidence::body($bytes))->assertCreated();
        $reference = Json::string($registered, 'item.reference');
        $parts = Json::rows($registered, 'upload.parts');
        expect($parts)->toHaveCount(3);

        // Interrupt after one part, then resume from the missing ones.
        $put = function (array $part) use ($bytes): void {
            assert(is_int($part['number']) && is_int($part['size']) && is_string($part['url']));
            Http::withBody(substr($bytes, ($part['number'] - 1) * 5 * 1024 * 1024, $part['size']), 'application/octet-stream')->put($part['url'])->throw();
        };
        $put($parts[0]);
        $resumed = $api->get("{$base}/{$reference}/upload")->assertOk();
        expect($resumed->json('uploaded_count'))->toBe(1)->and(array_column(Json::rows($resumed, 'parts'), 'number'))->toBe([2, 3]);
        foreach (Json::rows($resumed, 'parts') as $part) {
            $put($part);
        }
        $api->post("{$base}/{$reference}/complete")->assertOk()->assertJsonPath('state', 'verifying');

        $item = Evidence::verify(Json::string($registered, 'item.id'));
        $digest = hash('sha256', $bytes);
        expect($item->state)->toBe(EvidenceState::Stored)
            ->and($store->size("originals/sha256/{$digest}"))->toBe(strlen($bytes))
            ->and($store->size("staging/{$item->id}"))->toBeNull();

        $client->putObject(['Bucket' => $dropbox, 'Key' => 'same.bin', 'Body' => $bytes]);
        $second = $api->post("{$base}/by-uri", [...Evidence::body($bytes), 'uri' => "s3://{$dropbox}/same.bin"])->assertCreated();
        $copied = Evidence::verify(Json::string($second, 'id'));
        expect($copied->state)->toBe(EvidenceState::Stored)->and($copied->evidence_object_id)->toBe($item->evidence_object_id)
            ->and(EvidenceItem::query()->count())->toBe(2);
    });
});

it('removes every version and delete marker of a key and leaves its neighbours, against a real S3', function (): void {
    withScratchS3(function (S3Client $client, string $bucket): void {
        $client->putBucketVersioning(['Bucket' => $bucket, 'VersioningConfiguration' => ['Status' => 'Enabled']]);
        $store = new S3ObjectStore($client, $client, $bucket);
        foreach (['one', 'two'] as $body) {
            $client->putObject(['Bucket' => $bucket, 'Key' => 'originals/sha256/abc', 'Body' => $body]);
        }
        $client->deleteObject(['Bucket' => $bucket, 'Key' => 'originals/sha256/abc']);
        $client->putObject(['Bucket' => $bucket, 'Key' => 'originals/sha256/abc', 'Body' => 'three']);
        $client->putObject(['Bucket' => $bucket, 'Key' => 'originals/sha256/abcdef', 'Body' => 'neighbour']);
        $keys = static function () use ($client, $bucket): array {
            $listed = $client->listObjectVersions(['Bucket' => $bucket]);
            /** @var list<array{Key: string}> $entries */
            $entries = [...(array) ($listed['Versions'] ?? []), ...(array) ($listed['DeleteMarkers'] ?? [])];

            return array_values(array_unique(array_column($entries, 'Key')));
        };
        expect($keys())->toEqualCanonicalizing(['originals/sha256/abc', 'originals/sha256/abcdef']);

        $store->deleteAllVersions('originals/sha256/abc');
        $store->deleteAllVersions('originals/sha256/abc');

        expect($keys())->toBe(['originals/sha256/abcdef']);
    });
});
