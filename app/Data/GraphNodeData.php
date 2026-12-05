<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Records\ReviewState;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GraphNodeData extends Data
{
    /**
     * @param  int  $depth  hops from the root; 0 is the root
     * @param  int  $hidden_neighbours  neighbours (after filters) not in the view
     * @param  list<GraphVerdictData>  $verdicts  live Verdicts on the Observation
     * @param  list<GraphEventData>  $events  Events linked to the Observation, by time
     * @param  list<ReachData>  $reach  derived reach: on a Host the Exposures reaching it, on an Exposure or Software the Hosts reached
     */
    public function __construct(
        public string $code,
        public Kind $kind,
        public string $name,
        public PrincipalKind $author_kind,
        public ReviewState $review_state,
        public int $depth,
        public int $hidden_neighbours,
        #[DataCollectionOf(GraphVerdictData::class)]
        public array $verdicts,
        #[DataCollectionOf(GraphEventData::class)]
        public array $events,
        #[DataCollectionOf(ReachData::class)]
        public array $reach,
    ) {}
}
