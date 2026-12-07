<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `status` is the applied filter (`all` or an `ImportListFilter` value); `counts` ignore it so the chips stay stable; `total` counts the Imports the filter matches, of which `imports` is one page. */
#[TypeScript]
final class ImportListPageData extends Data
{
    /**
     * @param  list<ImportData>  $imports
     * @param  array<string, int>  $counts
     */
    public function __construct(
        #[DataCollectionOf(ImportData::class)]
        public array $imports,
        public string $status,
        public array $counts,
        public bool $can_push,
        public int $total,
        public int $offset,
        public int $limit,
    ) {}
}
