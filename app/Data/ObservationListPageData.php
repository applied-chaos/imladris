<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Kind;
use App\Observations\VerdictValue;
use App\Records\ReviewState;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of the Observation list; `filter` is the `field:value` text as given and `filter_error` says why it was refused (the rows are empty then); `kind_counts` ignores the Kind filter so the tabs keep their size. */
#[TypeScript]
final class ObservationListPageData extends Data
{
    /**
     * @param  list<ObservationRowData>  $rows
     * @param  array<string, int>  $kind_counts
     */
    public function __construct(
        #[DataCollectionOf(ObservationRowData::class)]
        public array $rows,
        public int $total,
        public int $offset,
        public int $limit,
        public string $q,
        public string $filter,
        public ?string $filter_error,
        public ?Kind $kind,
        public ?ReviewState $review_state,
        public ?VerdictValue $verdict,
        #[LiteralTypeScriptType('Record<string, number>')]
        public array $kind_counts,
        public int $live,
        public int $proposed,
        public ?string $first_proposed,
        public int $merged,
        public bool $show_merged,
        public bool $can_write,
    ) {}
}
