<?php

declare(strict_types=1);

namespace App\Evidence;

final readonly class MultipartUpload
{
    /** @param list<UploadPart> $parts */
    public function __construct(public string $uploadId, public int $partBytes, public array $parts) {}
}
