<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Import of a rollback with dependents and what it would tombstone. */
#[TypeScript]
final class RollbackPlanImportData extends Data
{
    /** @param  array<string, int>  $counts  records the rollback would tombstone, by type */
    public function __construct(
        public string $code,
        public ?string $source,
        public string $author,
        public string $author_kind,
        #[LiteralTypeScriptType('Record<string, number>')]
        public array $counts,
        public int $total,
    ) {}
}
