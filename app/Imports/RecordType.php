<?php

declare(strict_types=1);

namespace App\Imports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The `type` tag of a bundle record. Each case has a `Types\RecordHandler` in `RecordHandlers`. */
#[TypeScript]
enum RecordType: string
{
    case Observation = 'observation';
    case Relationship = 'relationship';
    case Event = 'event';
    case Finding = 'finding';
    case Verdict = 'verdict';
    case ClockSkew = 'clock_skew';
    case ReferenceLink = 'reference_link';
    case CourseOfAction = 'course_of_action';
    case Indicator = 'indicator';
}
