<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Per-option Event counts. Each facet is counted under every other filter but its own, so an option shows what choosing it would match. */
#[TypeScript]
final class TimelineCountsData extends Data
{
    /**
     * @param  list<TimelineCountData>  $kind  every Event kind
     * @param  list<TimelineCountData>  $review_state  every Review State
     * @param  list<TimelineCountData>  $citations  `cites` and `without`
     * @param  list<TimelineCountData>  $host  Host codes on matching Events, most Events first
     * @param  list<TimelineCountData>  $threat_actor  Threat Actor codes on matching Events, most Events first
     * @param  list<TimelineCountData>  $actor_side  every Actor side; Events without one count as `unknown`
     * @param  list<TimelineCountData>  $basis  every Basis, then `none` for Events without one
     */
    public function __construct(
        #[DataCollectionOf(TimelineCountData::class)]
        public array $kind,
        #[DataCollectionOf(TimelineCountData::class)]
        public array $review_state,
        #[DataCollectionOf(TimelineCountData::class)]
        public array $citations,
        #[DataCollectionOf(TimelineCountData::class)]
        public array $host,
        #[DataCollectionOf(TimelineCountData::class)]
        public array $threat_actor,
        #[DataCollectionOf(TimelineCountData::class)]
        public array $actor_side,
        #[DataCollectionOf(TimelineCountData::class)]
        public array $basis,
    ) {}
}
