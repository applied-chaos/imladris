<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\ClockSkew\EffectiveTime;
use App\Observations\Observation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Observation's time (ADR 0046). `earliest` and `latest` are the interval as stored (null is unknown), with the original
 * text, zone and the other clocks. `effective_earliest` and `effective_latest` are what views show: the stored interval,
 * shifted when a Clock-skew Correction applies, in which case `skew` says which.
 */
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
        public ?string $effective_earliest,
        public ?string $effective_latest,
        public ?SkewMarkerData $skew,
    ) {}

    public static function fromObservation(Observation $o, EffectiveTime $effective): self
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
            $effective->earliest?->toIso8601String(),
            $effective->latest?->toIso8601String(),
            $effective->correction === null ? null : SkewMarkerData::fromCorrection($effective->correction),
        );
    }
}
