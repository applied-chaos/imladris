<?php

declare(strict_types=1);

namespace App\Evidence;

use Carbon\CarbonImmutable;

final readonly class OpenUpload
{
    public function __construct(public string $key, public string $uploadId, public CarbonImmutable $initiatedAt) {}
}
