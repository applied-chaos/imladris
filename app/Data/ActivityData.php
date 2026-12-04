<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Records\AuditAction;
use App\Records\ReviewState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An audit entry reduced to what the Overview feed shows: no snapshots, so nothing Restricted leaks. */
#[TypeScript]
final class ActivityData extends Data
{
    public function __construct(
        public int $sequence,
        public string $occurred_at,
        public string $author,
        public PrincipalKind $author_kind,
        public string $entity_type,
        public AuditAction $action,
        public ?string $code,
        public ?ReviewState $review_state = null,
    ) {}
}
