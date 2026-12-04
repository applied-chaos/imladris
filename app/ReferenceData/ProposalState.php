<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ProposalState: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
