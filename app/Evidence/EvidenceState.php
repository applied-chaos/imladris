<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where an Evidence Item is between registration and verified bytes; `stored`, `failed` and `purged` are final; a purged Item keeps its digest and nothing else. */
#[TypeScript]
enum EvidenceState: string
{
    case Registered = 'registered';
    case Uploading = 'uploading';
    case Verifying = 'verifying';
    case Stored = 'stored';
    case Failed = 'failed';
    case Purged = 'purged';
}
