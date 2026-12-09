<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the removal used a stale version; `current` is the stored Role Grant. */
#[TypeScript]
final class StaleRoleGrant extends Data
{
    public function __construct(public string $message, public RoleGrantData $current, public string $code = 'version.stale') {}
}
