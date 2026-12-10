<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\ClockSkew\ClockSkewCorrection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A Clock-skew Correction on one source. `offset_seconds` is added to a stored time to get the real one (a clock running four
 * minutes fast is -240) for times in `[valid_from, valid_until)`.
 */
#[TypeScript]
final class ClockSkewCorrectionData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public int $version,
        public string $incident_reference,
        public string $source,
        public string $source_name,
        public int $offset_seconds,
        public string $valid_from,
        public string $valid_until,
        public string $rationale,
        public ?string $agent_run_id,
        public ?string $recorded_by,
        public string $recorded_at,
    ) {}

    /** Load `incident`, `entity.current` and `ClockSkewCorrection::RELATIONS` first. */
    public static function fromCorrection(ClockSkewCorrection $correction): self
    {
        return new self(
            $correction->id,
            $correction->reference,
            $correction->version,
            $correction->incident->reference,
            $correction->sourceReference(),
            $correction->item !== null ? $correction->item->original_path : ($correction->entity?->current?->typed()->name ?? $correction->sourceReference()),
            $correction->offset_seconds,
            $correction->valid_from->toIso8601String(),
            $correction->valid_until->toIso8601String(),
            $correction->rationale,
            $correction->agent_run_id,
            $correction->author?->username,
            $correction->updated_at->toIso8601String(),
        );
    }
}
