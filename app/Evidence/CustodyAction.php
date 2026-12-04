<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CustodyAction: string
{
    case Collected = 'collected';
    case Accessed = 'accessed';
    case Transferred = 'transferred';
    case Exported = 'exported';
    case Verified = 'verified';
    case RestrictionChanged = 'restriction_changed';
    case RedactionCreated = 'redaction_created';
}
