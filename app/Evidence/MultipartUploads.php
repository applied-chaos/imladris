<?php

declare(strict_types=1);

namespace App\Evidence;

/** The S3 multipart protocol as the app uses it: begin with presigned part URLs, then complete. */
interface MultipartUploads
{
    /** Starts an upload of `$size` bytes in parts of `$partBytes`, with one presigned PUT URL per part. */
    public function begin(string $key, int $size, int $partBytes): MultipartUpload;

    /**
     * Assembles the uploaded parts into the object at `$key`. Calling it again for an upload that already
     * completed is a no-op.
     *
     * @param  list<CompletedPart>  $parts
     */
    public function complete(string $key, string $uploadId, array $parts): void;
}
