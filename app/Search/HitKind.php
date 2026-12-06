<?php

declare(strict_types=1);

namespace App\Search;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum HitKind: string
{
    case Observation = 'observation';
    case Relationship = 'relationship';
    case Finding = 'finding';
    case Event = 'event';
    case Verdict = 'verdict';
    case Evidence = 'evidence';
    case Import = 'import';
    case ReferenceLink = 'reference_link';
    case ClockSkew = 'clock_skew';
    case Indicator = 'indicator';
    case Action = 'action';
    case Tag = 'tag';
}
