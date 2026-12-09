<?php

declare(strict_types=1);

namespace App\Purges;

use Carbon\CarbonImmutable;

/** One Purge behind an Observation: `reference` is what was purged (the Observation itself, or Evidence it cites). */
final readonly class PurgedPoint
{
    public function __construct(public string $reference, public CarbonImmutable $at, public string $reason, public bool $contentGone) {}
}
