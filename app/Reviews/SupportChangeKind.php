<?php

declare(strict_types=1);

namespace App\Reviews;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What happened behind an Assertion that its Reviewer may not have seen. */
#[TypeScript]
enum SupportChangeKind: string
{
    case Retraction = 'retraction';
    case ClockSkew = 'clock_skew';
    case Refutation = 'refutation';
    case Purge = 'purge';
}
