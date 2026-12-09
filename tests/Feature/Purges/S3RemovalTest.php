<?php

declare(strict_types=1);

use App\Evidence\S3ObjectStore;
use App\Support\Scalar;
use Aws\Command;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\Middleware;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Response;

/**
 * @param  list<object>  $replies
 * @return array{S3ObjectStore, ArrayObject<int, array{name: string, params: array<string, mixed>}>}
 */
function scriptedStore(array $replies): array
{
    /** @var ArrayObject<int, array{name: string, params: array<string, mixed>}> $seen */
    $seen = new ArrayObject;
    $handler = new MockHandler($replies);
    $client = new S3Client([
        'version' => 'latest',
        'region' => 'us-east-1',
        'credentials' => ['key' => 'k', 'secret' => 's'],
        'handler' => $handler,
        'use_path_style_endpoint' => true,
        'endpoint' => 'http://s3.test',
    ]);
    $client->getHandlerList()->appendInit(Middleware::tap(static function (CommandInterface $command) use ($seen): void {
        /** @var array<string, mixed> $params */
        $params = $command->toArray();
        $seen[] = ['name' => $command->getName(), 'params' => $params];
    }), 'record');

    return [new S3ObjectStore($client, $client, 'imladris'), $seen];
}

it('deletes every version and delete marker of exactly that key, across pages, and leaves no new marker', function (): void {
    [$store, $seen] = scriptedStore([
        new Result(['IsTruncated' => true, 'NextKeyMarker' => 'originals/sha256/abc', 'NextVersionIdMarker' => 'v2', 'Versions' => [
            ['Key' => 'originals/sha256/abc', 'VersionId' => 'v1'],
            ['Key' => 'originals/sha256/abc', 'VersionId' => 'v2'],
        ]]),
        new Result([]), new Result([]),
        new Result(['IsTruncated' => false, 'Versions' => [
            ['Key' => 'originals/sha256/abc', 'VersionId' => 'v3'],
            ['Key' => 'originals/sha256/abcdef', 'VersionId' => 'other'],
        ], 'DeleteMarkers' => [['Key' => 'originals/sha256/abc', 'VersionId' => 'm1']]]),
        new Result([]), new Result([]),
        new AwsException('missing', new Command('HeadObject'), ['response' => new Response(404)]),
    ]);

    $store->deleteAllVersions('originals/sha256/abc');

    $calls = $seen->getArrayCopy();
    $deleted = array_map(static fn (array $call): string => Scalar::string($call['params']['VersionId'] ?? 'plain'), array_values(array_filter($calls, static fn (array $call): bool => $call['name'] === 'DeleteObject')));
    $lists = array_values(array_filter($calls, static fn (array $call): bool => $call['name'] === 'ListObjectVersions'));
    expect($deleted)->toBe(['v1', 'v2', 'v3', 'm1'])->and($lists)->toHaveCount(2)
        ->and($lists[1]['params']['KeyMarker'])->toBe('originals/sha256/abc')->and($lists[1]['params']['VersionIdMarker'])->toBe('v2');
});

it('abandons an unfinished upload and ignores one that is already gone', function (): void {
    [$store, $seen] = scriptedStore([
        new Result([]),
        new AwsException('gone', new Command('AbortMultipartUpload'), ['code' => 'NoSuchUpload']),
    ]);

    $store->abortMultipart('staging/x', 'upload-1');
    $store->abortMultipart('staging/x', 'upload-1');

    $calls = $seen->getArrayCopy();
    expect(array_column($calls, 'name'))->toBe(['AbortMultipartUpload', 'AbortMultipartUpload'])->and($calls[0]['params']['UploadId'])->toBe('upload-1');
});

it('deletes the plain object of a bucket that lists no versions', function (): void {
    [$store, $seen] = scriptedStore([new Result(['IsTruncated' => false]), new Result(['ContentLength' => 4]), new Result([])]);

    $store->deleteAllVersions('originals/sha256/abc');

    $calls = $seen->getArrayCopy();
    expect(array_column($calls, 'name'))->toBe(['ListObjectVersions', 'HeadObject', 'DeleteObject'])->and($calls[2]['params'])->not->toHaveKey('VersionId');
});
