<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CitationFilter: string
{
    case All = 'all';
    case Cites = 'cites';
    case Without = 'without';
}
