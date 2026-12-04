<?php

declare(strict_types=1);

namespace App\Evidence;

use Carbon\CarbonImmutable;

final readonly class Verification
{
    public function __construct(public string $sha256, public bool $matches, public CarbonImmutable $checkedAt) {}
}
