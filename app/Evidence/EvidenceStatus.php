<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Only `registered` Evidence may be cited; `pending` awaits hash verification and `failed` did not match (ADR 0017). */
#[TypeScript]
enum EvidenceStatus: string
{
    case Pending = 'pending';
    case Registered = 'registered';
    case Failed = 'failed';
}
