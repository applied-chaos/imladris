<?php

declare(strict_types=1);

namespace App\Records;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an `audit_log` row records; the value is the string stored in `action`. */
#[TypeScript]
enum AuditAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Exported = 'exported';
    case PurgeRequested = 'purge_requested';
    case Completed = 'completed';
    case Purged = 'purged';
    case Closed = 'closed';
    case TokenIssued = 'token_issued';
    case TokenRevoked = 'token_revoked';
}
