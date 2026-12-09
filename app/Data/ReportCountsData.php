<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How many Assertions stood at each Disposition at the as-of time (`proposed` is the unreviewed ones), and how many of the accepted or disputed ones were `stale`. */
#[TypeScript]
final class ReportCountsData extends Data
{
    public function __construct(
        public int $accepted,
        public int $disputed,
        public int $proposed,
        public int $refuted,
        public int $superseded,
        public int $withdrawn,
        public int $stale,
    ) {}
}
