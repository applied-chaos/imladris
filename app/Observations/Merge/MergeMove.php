<?php

declare(strict_types=1);

namespace App\Observations\Merge;

/** What one MergeParticipant would move. */
final readonly class MergeMove
{
    /** @param list<array{absorbed: string, survivor: string}> $collisions */
    public function __construct(public string $name, public string $label, public int $count, public array $collisions) {}
}
