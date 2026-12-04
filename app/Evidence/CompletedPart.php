<?php

declare(strict_types=1);

namespace App\Evidence;

final readonly class CompletedPart
{
    public function __construct(public int $number, public string $etag) {}
}
