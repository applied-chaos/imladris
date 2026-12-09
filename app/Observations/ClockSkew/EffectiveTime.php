<?php

declare(strict_types=1);

namespace App\Observations\ClockSkew;

use Carbon\CarbonImmutable;

/**
 * The interval a view shows for an Observation: each end as stored, or shifted by the Clock-skew Correction whose window holds it (null is unknown).
 * `correction` is the one that moved the earliest end, else the latest; `partial` means one end was corrected and the other lay outside every window.
 */
final readonly class EffectiveTime
{
    public function __construct(public ?CarbonImmutable $earliest, public ?CarbonImmutable $latest, public ?ClockSkewCorrection $correction, public bool $partial = false) {}
}
