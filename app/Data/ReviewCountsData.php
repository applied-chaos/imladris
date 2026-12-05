<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Proposed claims per kind, ignoring the queue's filters. A new `ReviewKind` adds its field. */
#[TypeScript]
final class ReviewCountsData extends Data
{
    public function __construct(
        public int $all,
        public int $finding,
        public int $relationship,
        public int $verdict,
        public int $reference_link,
        public int $observation,
        public int $event,
        public int $clock_skew,
        public int $course_of_action,
        public int $indicator,
    ) {}
}
