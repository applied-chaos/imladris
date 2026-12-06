<?php

declare(strict_types=1);

namespace App\Reports\Selection;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum EventsLayout: string
{
    case Table = 'table';
    case Grouped = 'grouped';
}
