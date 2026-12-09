<?php

declare(strict_types=1);

namespace App\Reviews;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Whether the Assertion needs a Reviewer: derived from the Reviews and what lies behind it, never stored. */
#[TypeScript]
enum ReviewStatus: string
{
    case Unreviewed = 'unreviewed';
    case Reviewed = 'reviewed';
    case Stale = 'stale';
}
