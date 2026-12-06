<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How many Events one filter option would match. */
#[TypeScript]
final class TimelineCountData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public int $count,
    ) {}
}
