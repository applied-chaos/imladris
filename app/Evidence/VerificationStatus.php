<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum VerificationStatus: string
{
    case Complete = 'complete';
    case Queued = 'queued';
}
