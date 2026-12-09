<?php

declare(strict_types=1);

namespace App\Observations\ClockSkew;

use Carbon\CarbonImmutable;

/** The interval a view shows for an Observation: the stored one, or shifted by the Clock-skew Correction that applies (null is unknown). */
final readonly class EffectiveTime
{
    public function __construct(public ?CarbonImmutable $earliest, public ?CarbonImmutable $latest, public ?ClockSkewCorrection $correction) {}
}
