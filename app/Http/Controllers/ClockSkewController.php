<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SkewData;
use App\Data\StaleClockSkew;
use App\Http\Requests\ClockSkewRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\StaleRecord;
use App\Timeline\ClockSkew;
use App\Timeline\ClockSkews;
use App\Timeline\EventViews;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClockSkewController extends Controller
{
    public function __construct(private readonly ClockSkews $skews, private readonly EventViews $views) {}

    /**
     * Every live Clock Skew in the Incident, by Host code. Proposed and rejected ones are listed but shift nothing.
     *
     * @return list<SkewData>
     */
    #[Response(200, 'Clock Skews', type: 'list<SkewData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return $this->views->skewsOf($access->incident);
    }

    /**
     * The Host's Clock Skew; 404 when it has none.
     */
    #[Response(200, 'The Clock Skew', type: 'SkewData')]
    public function show(Request $request, string $code, string $host): SkewData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return $this->views->skew($this->skews->forHost($this->skews->host($access->incident, $host)));
    }

    /**
     * Set the Host's Clock Skew: seconds to add to the times it recorded, backed by at least one Citation. Replaces the earlier one. Only an accepted Clock Skew shifts times; an Agent's starts `proposed` and an Agent cannot replace an accepted one.
     */
    #[Response(200, 'The Clock Skew', type: 'SkewData')]
    public function update(ClockSkewRequest $request, string $code, string $host): SkewData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $skew = $this->skews->replace($access->incident, $this->skews->host($access->incident, $host), $request->offsetSeconds(), $request->note(), $request->citations(), $principal);

        return $this->views->skew($skew);
    }

    /**
     * Remove the Host's Clock Skew; it stays in the history. Send `?version=`.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version; the body carries the current Clock Skew', type: 'StaleClockSkew')]
    public function destroy(Request $request, string $code, string $host): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $skew = $this->skews->forHost($this->skews->host($access->incident, $host));

        try {
            $this->skews->clear($skew, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            return $this->stale($stale);
        }

        return response()->noContent();
    }

    private function stale(StaleRecord $stale): JsonResponse
    {
        $current = $stale->current;
        assert($current instanceof ClockSkew);

        return response()->json(new StaleClockSkew($stale->getMessage(), $this->views->skew($current)), 409);
    }
}
