<?php

declare(strict_types=1);

namespace App\Tags;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum TagColour: string
{
    case Red = 'red';
    case Orange = 'orange';
    case Amber = 'amber';
    case Green = 'green';
    case Teal = 'teal';
    case Blue = 'blue';
    case Purple = 'purple';
    case Pink = 'pink';
}
