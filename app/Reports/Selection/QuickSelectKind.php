<?php

declare(strict_types=1);

namespace App\Reports\Selection;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum QuickSelectKind: string
{
    case Tag = 'tag';
    case SavedFilter = 'saved_filter';
}
