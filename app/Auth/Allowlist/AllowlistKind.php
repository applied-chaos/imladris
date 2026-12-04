<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum AllowlistKind: string
{
    case Email = 'email';
    case Username = 'username';
}
