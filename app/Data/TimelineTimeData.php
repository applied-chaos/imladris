<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where an item sits in time (ADR 0046): null is a bound nobody knows, never filled in. `stored_*` differs from `earliest`/`latest` only when `skew` says a Clock-skew Correction shifted an Observation. */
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
