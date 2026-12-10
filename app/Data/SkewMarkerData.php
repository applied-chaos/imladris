<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\ClockSkew\ClockSkewCorrection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The marker on a time a Clock-skew Correction shifted: which correction, by how much and why. `partial` means only one end of the interval lay in a correction window, so the other is as stored. */
#[TypeScript]
final class SkewMarkerData extends Data
{
    public function __construct(public string $correction_id, public string $source, public int $offset_seconds, public string $rationale, public bool $partial) {}

    public static function fromCorrection(ClockSkewCorrection $correction, bool $partial = false): self
    {
        return new self($correction->id, $correction->sourceReference(), $correction->offset_seconds, $correction->rationale, $partial);
    }
}
