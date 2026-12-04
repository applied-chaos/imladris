<?php

declare(strict_types=1);

namespace App\Observations\Merge;

/** One field of the two Observations being merged and how they differ. */
final readonly class FieldComparison
{
    /**
     * @param  string|int|list<string>|null  $survivor
     * @param  string|int|list<string>|null  $absorbed
     */
    public function __construct(
        public string $field,
        public string|int|array|null $survivor,
        public string|int|array|null $absorbed,
        public FieldState $state,
    ) {}
}
