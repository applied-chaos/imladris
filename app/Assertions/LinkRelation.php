<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum LinkRelation: string
{
    case Supports = 'supports';
    case Contradicts = 'contradicts';
}
