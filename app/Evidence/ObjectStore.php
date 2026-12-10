<?php

declare(strict_types=1);

namespace App\Evidence;

use DateTimeInterface;
use Psr\Http\Message\StreamInterface;

/** The one boundary to S3 (ADR 0042): the real client in production, an in-memory fake in tests. */
interface ObjectStore
{
    public function bucket(): string;

    public function initiateMultipart(string $key): string;

    public function presignPart(string $key, string $uploadId, int $number, DateTimeInterface $expires): string;

    /** @return list<UploadedPart>|null null when the upload no longer exists (completed or aborted) */
    public function listParts(string $key, string $uploadId): ?array;

    /** @param list<UploadedPart> $parts */
    public function completeMultipart(string $key, string $uploadId, array $parts): void;

    /** The object's size, or null when it does not exist. `$bucket` defaults to the app's own. */
    public function size(string $key, ?string $bucket = null): ?int;

    public function read(string $key): StreamInterface;

    /** Bytes `$first` to `$last` inclusive (zero-based); `$last` must lie within the object. */
    public function readRange(string $key, int $first, int $last): StreamInterface;

    /** Server-side copy from `$bucket` into the app's bucket. */
    public function copyFrom(string $bucket, string $sourceKey, string $key): void;

    public function delete(string $key): void;

    /** Remove the object for good: every version and delete marker, not just a new delete marker (ADR 0048). Absent is fine. */
    public function deleteAllVersions(string $key): void;

    /** @return list<OpenUpload> the multipart uploads still open under `$prefix` */
    public function listOpenUploads(string $prefix): array;

    /** Abandon an unfinished multipart upload, so its parts are freed. Already gone is fine. */
    public function abortMultipart(string $key, string $uploadId): void;
}
