<?php

declare(strict_types=1);

namespace App\Findings\Support;

use App\Citations\Stance;

/** A Citation from a claim to `$target`. */
final readonly class SupportCitation
{
    public function __construct(public Node $target, public Stance $stance, public string $locator = '', public string $excerpt = '') {}
}
