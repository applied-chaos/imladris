<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A finished rollback of an Import with its dependent Imports. */
#[TypeScript]
final class ImportRollbackData extends Data
{
    /** @param  list<ImportData>  $imports  in rollback order */
    public function __construct(
        public string $root,
        public string $rolled_back_at,
        public string $rolled_back_by,
        #[DataCollectionOf(ImportData::class)]
        public array $imports,
    ) {}
}
