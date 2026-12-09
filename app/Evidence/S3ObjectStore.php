<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Support\Scalar;
use Aws\Exception\AwsException;
use Aws\S3\ObjectCopier;
use Aws\S3\S3Client;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Psr\Http\Message\StreamInterface;

final readonly class S3ObjectStore implements ObjectStore
{
    /** @param S3Client $signer built with the address clients reach, which may differ from `$client`'s */
    public function __construct(private S3Client $client, private S3Client $signer, private string $bucket) {}

    /** The `s3` filesystem disk's settings; presigned URLs use `evidence.public_endpoint` when clients reach S3 by another address. */
    public static function fromConfig(): self
    {
        $disk = config()->array('filesystems.disks.s3');
        $client = static function (mixed $endpoint) use ($disk): S3Client {
            $token = $disk['token'] ?? null;

            return new S3Client(array_filter([
                'version' => 'latest',
                'region' => $disk['region'] ?? 'us-east-1',
                'endpoint' => is_string($endpoint) && $endpoint !== '' ? $endpoint : null,
                'use_path_style_endpoint' => (bool) ($disk['use_path_style_endpoint'] ?? false),
                'credentials' => ['key' => $disk['key'] ?? '', 'secret' => $disk['secret'] ?? '', 'token' => is_string($token) && $token !== '' ? $token : null],
            ], static fn (mixed $value): bool => $value !== null));
        };
        $internal = $disk['endpoint'] ?? null;
        $public = config('evidence.public_endpoint');

        return new self($client($internal), $client($public ?: $internal), config()->string('filesystems.disks.s3.bucket'));
    }

    public function bucket(): string
    {
        return $this->bucket;
    }

    public function initiateMultipart(string $key): string
    {
        $uploadId = $this->client->createMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key])['UploadId'];
        assert(is_string($uploadId));

        return $uploadId;
    }

    public function presignPart(string $key, string $uploadId, int $number, DateTimeInterface $expires): string
    {
        $command = $this->signer->getCommand('UploadPart', ['Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId, 'PartNumber' => $number]);

        return (string) $this->signer->createPresignedRequest($command, $expires)->getUri();
    }

    public function listParts(string $key, string $uploadId): ?array
    {
        $parts = [];
        $marker = 0;
        do {
            try {
                $page = $this->client->listParts(['Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId, 'PartNumberMarker' => $marker]);
            } catch (AwsException $e) {
                if ($e->getAwsErrorCode() === 'NoSuchUpload') {
                    return null;
                }
                throw $e;
            }
            /** @var list<array<string, mixed>> $listed */
            $listed = $page['Parts'] ?? [];
            foreach ($listed as $part) {
                $parts[] = new UploadedPart(Scalar::int($part['PartNumber']), Scalar::int($part['Size']), Scalar::string($part['ETag']));
            }
            $marker = Scalar::int($page['NextPartNumberMarker'] ?? 0);
        } while ($page['IsTruncated'] ?? false);

        return $parts;
    }

    public function completeMultipart(string $key, string $uploadId, array $parts): void
    {
        $this->client->completeMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => array_map(static fn (UploadedPart $part): array => ['PartNumber' => $part->number, 'ETag' => $part->etag], $parts)],
        ]);
    }

    public function size(string $key, ?string $bucket = null): ?int
    {
        try {
            return Scalar::int($this->client->headObject(['Bucket' => $bucket ?? $this->bucket, 'Key' => $key])['ContentLength']);
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }
            throw $e;
        }
    }

    public function read(string $key): StreamInterface
    {
        $body = $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $key])['Body'];
        assert($body instanceof StreamInterface);

        return $body;
    }

    public function readRange(string $key, int $first, int $last): StreamInterface
    {
        $body = $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $key, 'Range' => "bytes={$first}-{$last}"])['Body'];
        assert($body instanceof StreamInterface);

        return $body;
    }

    public function copyFrom(string $bucket, string $sourceKey, string $key): void
    {
        new ObjectCopier($this->client, ['Bucket' => $bucket, 'Key' => $sourceKey], ['Bucket' => $this->bucket, 'Key' => $key])->copy();
    }

    public function delete(string $key): void
    {
        $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
    }

    public function deleteAllVersions(string $key): void
    {
        $keyMarker = null;
        $versionMarker = null;
        do {
            $page = $this->client->listObjectVersions(array_filter(['Bucket' => $this->bucket, 'Prefix' => $key, 'KeyMarker' => $keyMarker, 'VersionIdMarker' => $versionMarker]));
            /** @var list<array<string, mixed>> $versions */
            $versions = $page['Versions'] ?? [];
            /** @var list<array<string, mixed>> $markers */
            $markers = $page['DeleteMarkers'] ?? [];
            $entries = [...$versions, ...$markers];
            foreach ($entries as $entry) {
                // `Prefix` also matches longer keys; only this exact key may go.
                if (($entry['Key'] ?? null) === $key) {
                    $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $key, 'VersionId' => Scalar::string($entry['VersionId'] ?? 'null')]);
                }
            }
            $truncated = (bool) ($page['IsTruncated'] ?? false);
            $keyMarker = $truncated ? Scalar::string($page['NextKeyMarker'] ?? '') : null;
            $versionMarker = $truncated ? Scalar::string($page['NextVersionIdMarker'] ?? '') : null;
        } while ($truncated);
        // A bucket that is not versioned lists no versions on some servers. On a versioned one a plain delete would leave a new delete marker, so only an object still there is deleted.
        if ($this->size($key) !== null) {
            $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
        }
    }

    public function listOpenUploads(string $prefix): array
    {
        $open = [];
        $keyMarker = null;
        $uploadMarker = null;
        do {
            $page = $this->client->listMultipartUploads(array_filter(['Bucket' => $this->bucket, 'Prefix' => $prefix, 'KeyMarker' => $keyMarker, 'UploadIdMarker' => $uploadMarker]));
            /** @var list<array<string, mixed>> $uploads */
            $uploads = $page['Uploads'] ?? [];
            foreach ($uploads as $upload) {
                $initiated = $upload['Initiated'] ?? null;
                $open[] = new OpenUpload(
                    Scalar::string($upload['Key']),
                    Scalar::string($upload['UploadId']),
                    $initiated instanceof DateTimeInterface ? CarbonImmutable::instance($initiated) : CarbonImmutable::parse(Scalar::string($initiated)),
                );
            }
            $truncated = (bool) ($page['IsTruncated'] ?? false);
            $keyMarker = $truncated ? Scalar::string($page['NextKeyMarker'] ?? '') : null;
            $uploadMarker = $truncated ? Scalar::string($page['NextUploadIdMarker'] ?? '') : null;
        } while ($truncated);

        return $open;
    }

    public function abortMultipart(string $key, string $uploadId): void
    {
        try {
            $this->client->abortMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId]);
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() !== 'NoSuchUpload') {
                throw $e;
            }
        }
    }
}
