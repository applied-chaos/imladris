<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ProposalAction: string
{
    case Create = 'create';
    case Edit = 'edit';
}
