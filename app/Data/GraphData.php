<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GraphData extends Data
{
    /**
     * @param  list<GraphNodeData>  $nodes  nearest the root first
     * @param  list<GraphEdgeData>  $edges
     * @param  list<GraphReferenceData>  $references  typed Observation references between drawn nodes
     * @param  int  $total_observations  live Observations in the Incident, drawn or not
     * @param  int  $next_hop_adds  nodes one more hop from the root would add
     * @param  list<string>  $available_types  Relationship types in this Incident
     */
    public function __construct(
        public string $root,
        public int $depth,
        #[DataCollectionOf(GraphNodeData::class)]
        public array $nodes,
        #[DataCollectionOf(GraphEdgeData::class)]
        public array $edges,
        public int $total_observations,
        public int $next_hop_adds,
        public array $available_types,
        #[DataCollectionOf(GraphReferenceData::class)]
        public array $references,
    ) {}
}
