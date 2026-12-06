<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A rollback of an Import with the Imports that depend on it (ADR 0039): the Imports newest first, and the claims that block it. */
#[TypeScript]
final class DependentRollbackPreviewData extends Data
{
    /**
     * @param  list<RollbackPlanImportData>  $imports  in rollback order
     * @param  list<ImportDependentData>  $blockers  live claims no Import in the set created that rest on what it would tombstone
     */
    public function __construct(
        public string $code,
        #[DataCollectionOf(RollbackPlanImportData::class)]
        public array $imports,
        public int $total,
        #[DataCollectionOf(ImportDependentData::class)]
        public array $blockers,
    ) {}
}
