<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\GraphData;
use App\Graph\RelationshipGraph;
use App\Graph\ReviewFilter;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class GraphController extends Controller
{
    public function __construct(private readonly RelationshipGraph $graph) {}

    /**
     * The Relationship neighbourhood of an Observation, `depth` hops out (1 to 3), for the explorer. `expand[]` opens one more hop at those nodes, `type[]` keeps only those Relationship types, `since` and `until` bound the Relationship times, and `review_state=accepted` hides proposed records. Rejected Observations and Relationships are never drawn.
     */
    #[Response(200, 'Nodes and edges around the root', type: 'GraphData')]
    public function __invoke(Request $request, string $code): GraphData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate([
            'root' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'depth' => ['sometimes', 'integer', 'min:1', 'max:'.RelationshipGraph::MAX_DEPTH],
            'expand' => ['sometimes', 'array'],
            'expand.*' => ['string', 'regex:/^[A-Z]{2}-\d+$/'],
            'type' => ['sometimes', 'array'],
            'type.*' => ['string', 'max:64'],
            'since' => ['sometimes', 'date'],
            'until' => ['sometimes', 'date'],
            'review_state' => ['sometimes', Rule::enum(ReviewFilter::class)],
        ]);

        return $this->graph->build(
            $access->incident,
            $principal,
            $request->string('root')->toString(),
            $request->integer('depth', 2),
            array_values(array_filter($request->array('expand'), is_string(...))),
            array_values(array_filter($request->array('type'), is_string(...))),
            $request->has('since') ? CarbonImmutable::parse($request->string('since')->toString()) : null,
            $request->has('until') ? CarbonImmutable::parse($request->string('until')->toString()) : null,
            $request->enum('review_state', ReviewFilter::class) ?? ReviewFilter::IncludeProposed,
        );
    }
}
