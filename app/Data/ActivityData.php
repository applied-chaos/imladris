<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Records\AuditAction;
use App\Records\ReviewState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A run of consecutive audit entries by one author with one action on one kind of record, reduced to what the Overview feed shows: no snapshots, so nothing Restricted leaks. Time, code and Review State are the newest entry's. */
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
        /** entries in the run */
        public int $count = 1,
        /** distinct records in the run */
        public int $records = 1,
    ) {}
}
