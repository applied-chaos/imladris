<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why an item is on the Overview's "Needs attention" list. */
#[TypeScript]
enum AttentionKind: string
{
    case FindingUnsupported = 'finding_unsupported';
    case FindingRefuted = 'finding_refuted';
    case EvidencePending = 'evidence_pending';
    case TokenExpiring = 'token_expiring';
}
