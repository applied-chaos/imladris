<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of the Findings list, newest first; `total` counts every Finding the filter matches, `list.counts` the whole Incident. */
#[TypeScript]
final class FindingListPageData extends Data
{
    public function __construct(
        public FindingListData $list,
        public int $total,
        public int $offset,
        public int $limit,
    ) {}
}
