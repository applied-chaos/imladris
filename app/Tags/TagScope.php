<?php

declare(strict_types=1);

namespace App\Tags;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum TagScope: string
{
    case System = 'system';
    case Incident = 'incident';
}
