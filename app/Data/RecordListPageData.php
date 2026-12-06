<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of the Records list; `filter` is the `field:value` text as given and `filter_error` says why it was refused (the rows are empty then). */
#[TypeScript]
final class RecordListPageData extends Data
{
    /** @param  list<RecordRowData>  $rows */
    public function __construct(
        #[DataCollectionOf(RecordRowData::class)]
        public array $rows,
        public int $total,
        public int $offset,
        public int $limit,
        public string $filter,
        public ?string $filter_error,
    ) {}
}
