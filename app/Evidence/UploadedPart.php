<?php

declare(strict_types=1);

namespace App\Evidence;

final readonly class UploadedPart
{
    public function __construct(public int $number, public int $size, public string $etag) {}
}
