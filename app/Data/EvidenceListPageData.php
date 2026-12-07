<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of the Evidence list, newest first; `total` counts every item the filter matches. */
#[TypeScript]
final class EvidenceListPageData extends Data
{
    /** @param list<EvidenceData|RestrictedEvidenceData> $items */
    public function __construct(
        #[LiteralTypeScriptType('(App.Data.EvidenceData | App.Data.RestrictedEvidenceData)[]')]
        public array $items,
        public bool $can_add,
        public int $total,
        public int $offset,
        public int $limit,
        public EvidenceCountsData $counts,
        public string $filter = '',
        public ?string $filter_error = null,
    ) {}
}
