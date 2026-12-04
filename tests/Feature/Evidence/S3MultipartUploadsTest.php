<?php

declare(strict_types=1);

use App\Evidence\CompletedPart;
use App\Evidence\S3MultipartUploads;
use Aws\Command;
use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use Psr\Http\Message\RequestInterface;

/** @return array{0: S3MultipartUploads, 1: MockHandler, 2: list<array{string, array<string, mixed>}>} */
function s3Under(MockHandler $mock): array
{
    $sent = [];
    $make = static function (string $endpoint) use ($mock): S3Client {
        return new S3Client([
            'version' => 'latest', 'region' => 'us-east-1', 'endpoint' => $endpoint, 'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'k', 'secret' => 's'], 'handler' => $mock,
        ]);
    };

    return [new S3MultipartUploads($make('http://minio:9000'), $make('http://localhost:9000'), 'bucket', 30), $mock, $sent];
}

it('presigns one PUT URL per part against the address clients use', function (): void {
    [$uploads] = s3Under(new MockHandler([new Result(['UploadId' => 'abc'])]));

    $upload = $uploads->begin('evidence/x', 11, 5);

    expect($upload->uploadId)->toBe('abc')->and($upload->partBytes)->toBe(5)->and($upload->parts)->toHaveCount(3);
    parse_str((string) parse_url($upload->parts[1]->url, PHP_URL_QUERY), $query);
    expect($upload->parts[1]->url)->toStartWith('http://localhost:9000/bucket/evidence/x?')
        ->and($query)->toMatchArray(['partNumber' => '2', 'uploadId' => 'abc'])
        ->and($query)->toHaveKeys(['X-Amz-Signature', 'X-Amz-Expires']);
});

it('sends parts in order on completion and treats a repeat after success as done', function (): void {
    $seen = [];
    $mock = new MockHandler([
        function (CommandInterface $command, RequestInterface $request) use (&$seen): Result {
            $seen[] = $command->toArray();

            return new Result;
        },
        new AwsException('gone', new Command('CompleteMultipartUpload'), ['code' => 'NoSuchUpload']),
        new Result(['ContentLength' => 12]),
    ]);
    [$uploads] = s3Under($mock);
    $parts = [new CompletedPart(1, '"a"'), new CompletedPart(2, '"b"')];

    $uploads->complete('evidence/x', 'abc', $parts);
    $uploads->complete('evidence/x', 'abc', $parts);

    $command = $seen[0];
    assert(is_array($command['MultipartUpload']));
    expect($command['UploadId'])->toBe('abc')
        ->and($command['MultipartUpload']['Parts'])->toBe([['PartNumber' => 1, 'ETag' => '"a"'], ['PartNumber' => 2, 'ETag' => '"b"']]);
});
