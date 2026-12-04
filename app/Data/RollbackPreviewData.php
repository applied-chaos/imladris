<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RollbackPreviewData extends Data
{
    /**
     * @param  array<string, int>  $counts  records the rollback would tombstone, by type
     * @param  list<ImportDependentData>  $dependents
     */
    public function __construct(
        public string $code,
        #[LiteralTypeScriptType('Record<string, number>')]
        public array $counts,
        public int $total,
        #[DataCollectionOf(ImportDependentData::class)]
        public array $dependents,
    ) {}
}
