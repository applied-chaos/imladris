<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a link points at. */
#[TypeScript]
enum LinkTargetKind: string
{
    case Observation = 'observation';
    case Assertion = 'assertion';
}
