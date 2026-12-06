<?php

declare(strict_types=1);

namespace App\Reports\Selection;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum EventsMode: string
{
    case Highlighted = 'highlighted';
    case All = 'all';
}
