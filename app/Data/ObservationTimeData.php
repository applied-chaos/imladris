<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Observation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Observation's time as stored (ADR 0046): the interval (null is unknown), the original text and zone, and the other clocks. */
#[TypeScript]
final class ObservationTimeData extends Data
{
    public function __construct(
        public ?string $earliest,
        public ?string $latest,
        public ?string $source_timestamp,
        public ?string $source_timezone,
        public ?bool $timezone_assumed,
        public ?string $recorded_at,
        public ?string $discovered_at,
        public string $imported_at,
    ) {}

    public static function fromObservation(Observation $o): self
    {
        return new self(
            $o->occurred_earliest?->toIso8601String(),
            $o->occurred_latest?->toIso8601String(),
            $o->source_timestamp,
            $o->source_timezone,
            $o->timezone_assumed,
            $o->recorded_at?->toIso8601String(),
            $o->discovered_at?->toIso8601String(),
            $o->imported_at->toIso8601String(),
        );
    }
}
