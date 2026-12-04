<?php

declare(strict_types=1);

namespace App\Records;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an `audit_log` row records. */
#[TypeScript]
enum AuditAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
}
