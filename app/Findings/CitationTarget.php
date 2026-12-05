<?php

declare(strict_types=1);

namespace App\Findings;

use App\Findings\Support\NodeKind;

/** What a Finding can cite besides Evidence, which goes through `Citations`. */
enum CitationTarget: string
{
    case Relationship = 'relationship';
    case Finding = 'finding';
    case Verdict = 'verdict';
    case ReferenceLink = 'reference_link';
    case Event = 'event';
    case CourseOfAction = 'course_of_action';
    case Indicator = 'indicator';

    public function prefix(): string
    {
        return match ($this) {
            self::Relationship => 'RL',
            self::Finding => 'FD',
            self::Verdict => 'VD',
            self::ReferenceLink => 'LK',
            self::Event => 'EVT',
            self::CourseOfAction => 'CA',
            self::Indicator => 'IN',
        };
    }

    public function nodeKind(): NodeKind
    {
        return match ($this) {
            self::Relationship => NodeKind::Relationship,
            self::Finding => NodeKind::Finding,
            self::Verdict => NodeKind::Verdict,
            self::ReferenceLink => NodeKind::ReferenceLink,
            self::Event => NodeKind::Event,
            self::CourseOfAction => NodeKind::CourseOfAction,
            self::Indicator => NodeKind::Indicator,
        };
    }
}
