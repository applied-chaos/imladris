<?php

declare(strict_types=1);

namespace App\Filters;

/** One `field:value` term. `upper` is set only for a Range (`value..upper`). */
final readonly class Term
{
    public function __construct(
        public string $field,
        public Comparator $comparator,
        public string $value,
        public bool $negated = false,
        public ?string $upper = null,
    ) {}
}
