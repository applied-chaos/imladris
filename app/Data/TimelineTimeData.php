<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where an item sits in time (ADR 0046): the interval views show, null for a bound nobody knows (never filled in, never the
 * import time). `stored_*` is the interval as recorded; it differs from `earliest`/`latest` only when `skew` says a Clock-skew
 * Correction shifted an Observation. Action and Assertion times are as staff or the proposer gave them, never corrected.
 */
#[TypeScript]
final class TimelineTimeData extends Data
{
    public function __construct(
        public ?string $earliest,
        public ?string $latest,
        public ?string $stored_earliest,
        public ?string $stored_latest,
        public ?string $source_timestamp,
        public ?SkewMarkerData $skew,
    ) {}
}
