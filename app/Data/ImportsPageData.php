<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `selected` is the Import being read; the `can_*` flags mirror what the API would allow this caller. */
#[TypeScript]
final class ImportsPageData extends Data
{
    /** @param  list<ImportData>  $imports */
    public function __construct(
        #[DataCollectionOf(ImportData::class)]
        public array $imports,
        public ?ImportData $selected,
        public bool $can_push,
        public bool $can_accept,
        public bool $can_rollback,
        public bool $can_restore,
    ) {}
}
