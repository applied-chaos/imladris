<?php

declare(strict_types=1);

namespace App\Citations;

/** The records that can carry Citations. */
enum ClaimType: string
{
    case Observation = 'observation';
    case Relationship = 'relationship';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Finding = 'finding';
    case Event = 'event';
    case ClockSkew = 'clock_skew';
    case CourseOfAction = 'course_of_action';
    case Indicator = 'indicator';

    /** A Verdict stands on its Evidence (ADR 0006): it needs a supporting Citation from the start and for as long as it stands. */
    public function needsSupport(): bool
    {
        return $this === self::Verdict;
    }
}
