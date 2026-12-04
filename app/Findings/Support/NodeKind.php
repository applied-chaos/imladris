<?php

declare(strict_types=1);

namespace App\Findings\Support;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a node of the support graph is. A ticket adding a citing or cited record adds its case. */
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
}
