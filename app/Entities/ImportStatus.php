<?php

declare(strict_types=1);

namespace App\Entities;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The outcome of one item of a bulk Entity import. */
#[TypeScript]
enum ImportStatus: string
{
    case Created = 'created';
    case Existing = 'existing';
    case Clash = 'clash';
    case Invalid = 'invalid';
}
