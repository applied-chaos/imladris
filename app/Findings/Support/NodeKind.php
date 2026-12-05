<?php

declare(strict_types=1);

namespace App\Findings\Support;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a node of the support graph is. */
#[TypeScript]
enum NodeKind: string
{
    case Evidence = 'evidence';
    case Relationship = 'relationship';
    case Finding = 'finding';
    case Observation = 'observation';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Event = 'event';
    case ClockSkew = 'clock_skew';
    case CourseOfAction = 'course_of_action';
    case Indicator = 'indicator';
}
