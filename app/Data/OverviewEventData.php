<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OverviewEventData extends Data
{
    public function __construct(
        public string $code,
        public string $title,
        /** Clock Skew applied */
        public string $time,
    ) {}
}
