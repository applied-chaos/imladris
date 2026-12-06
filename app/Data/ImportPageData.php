<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The `can_*` flags mirror what the API would allow this caller. */
#[TypeScript]
final class ImportPageData extends Data
{
    public function __construct(
        public ImportData $import,
        public bool $can_accept,
        public bool $can_rollback,
        public bool $can_rollback_dependents,
        public bool $can_restore,
    ) {}
}
