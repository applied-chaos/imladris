<?php

declare(strict_types=1);

namespace App\Observations\Merge;

/** One field of the two Observations being merged and how they differ. */
final readonly class FieldComparison
{
    public function __construct(
        public string $field,
        public string|int|null $survivor,
        public string|int|null $absorbed,
        public FieldState $state,
    ) {}
}
