<?php

declare(strict_types=1);

namespace App\Evidence;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;

final readonly class S3MultipartUploads implements MultipartUploads
{
    /** @param S3Client $signer signs the part URLs; differs from `$client` when clients reach S3 at another address than the server does */
    public function __construct(
        private S3Client $client,
        private S3Client $signer,
        private string $bucket,
        private int $urlTtlMinutes,
    ) {}

    public function begin(string $key, int $size, int $partBytes): MultipartUpload
    {
        $uploadId = $this->client->createMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key])['UploadId'];
        assert(is_string($uploadId));

        $parts = [];
        for ($number = 1; $number <= (int) ceil($size / $partBytes); $number++) {
            $command = $this->signer->getCommand('UploadPart', [
                'Bucket' => $this->bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'PartNumber' => $number,
            ]);
            $parts[] = new UploadPart($number, (string) $this->signer->createPresignedRequest($command, "+{$this->urlTtlMinutes} minutes")->getUri());
        }

        return new MultipartUpload($uploadId, $partBytes, $parts);
    }

    public function complete(string $key, string $uploadId, array $parts): void
    {
        try {
            $this->client->completeMultipartUpload([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => array_map(
                    static fn (CompletedPart $part): array => ['PartNumber' => $part->number, 'ETag' => $part->etag],
                    $parts,
                )],
            ]);
        } catch (AwsException $e) {
            // A repeat after success: the upload id is gone but the object is there.
            if ($e->getAwsErrorCode() !== 'NoSuchUpload' || ! $this->client->doesObjectExistV2($this->bucket, $key)) {
                throw $e;
            }
        }
    }
}
