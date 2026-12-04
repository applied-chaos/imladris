<?php

declare(strict_types=1);

namespace App\Findings\Support;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why a chain does not end in Evidence. */
#[TypeScript]
enum Problem: string
{
    case NoEvidence = 'no_evidence';
    case Cycle = 'cycle';
    case Rejected = 'rejected';
    case Proposed = 'proposed';
}
