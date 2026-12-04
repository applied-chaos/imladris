<?php

declare(strict_types=1);

namespace App\Citations;

/** The records that can carry Citations. A citing ticket adds its own case here. */
enum ClaimType: string
{
    case Observation = 'observation';
    case Relationship = 'relationship';
    case Finding = 'finding';
    case Event = 'event';
    case ClockSkew = 'clock_skew';
}
