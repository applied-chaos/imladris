<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `environment` entries come from AUTH_ALLOWLIST / AUTH_ADMINS and cannot be changed here. */
#[TypeScript]
enum AllowlistSource: string
{
    case Settings = 'settings';
    case Environment = 'environment';
}
