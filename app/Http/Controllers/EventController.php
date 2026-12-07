<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\EventDetailData;
use App\Data\ObservationHistoryData;
use App\Data\StaleEvent;
use App\Http\Access\RequiresRole;
use App\Http\Requests\ObservationHistoryRequest;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Timeline\Event;
use App\Timeline\EventHistory;
use App\Timeline\Events;
use App\Timeline\EventViews;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EventController extends Controller
{
    public function __construct(private readonly Events $events, private readonly EventViews $views) {}

    /**
     * Record an Event with its time as the source clock recorded it (UTC or with an offset), optionally linked to Observations (`observations` involved, `sources`, `targets`; one role per Observation) and citing Evidence. Agents' Events start `proposed`.
     */
    #[Response(201, 'The Event with Clock Skew applied', type: 'EventDetailData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreEventRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $event = $this->events->record($access->incident, $request->event(), $principal);

        return response()->json($this->views->detail($access->incident, $event, $principal), 201);
    }

    /**
     * An Event with its Citations, the Clock Skew applied to it and the Findings citing it.
     */
    #[Response(200, 'The Event', type: 'EventDetailData')]
    public function show(Request $request, string $code, string $event): EventDetailData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->views->detail($access->incident, $this->events->find($access->incident, $event), $principal);
    }

    /**
     * Change an Event; send the `version` you read. A list of links (`observations`, `threat_actors`, `sources`, `targets`) replaces that list, and a code moved into a sent list leaves its old role; `confidence: null` clears it; `end_time: null` makes it a point in time.
     */
    #[Response(200, 'The updated Event', type: 'EventDetailData')]
    #[Response(409, 'Stale version; the body carries the current Event', type: StaleEvent::class)]
    #[RequiresRole(Role::Analyst)]
    public function update(UpdateEventRequest $request, string $code, string $event): EventDetailData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->events->find($access->incident, $event);

        $changed = $this->events->edit($item, $request->integer('version'), $request->columns(), $request->observations(), $request->threatActors(), $request->attackPatterns(), $request->software(), $principal, $request->sources(), $request->targets());

        return $this->views->detail($access->incident, $changed, $principal);
    }

    /**
     * Remove an Event recorded in error; it, its links and its Citations stay in the history. Send `?version=`. Refused while a Finding cites it.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version (body carries the current Event) or cited by a Finding', type: StaleEvent::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $event): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->events->find($access->incident, $event);

        $this->events->delete($item, $request->integer('version'), $principal);

        return response()->noContent();
    }

    /**
     * Audit log rows for this Event and its links, Citations and Attack Pattern or software links, newest first. Citations of Restricted Evidence the reader is not named on lose locator and excerpt.
     */
    #[Response(200, 'A page of history', type: 'ObservationHistoryData')]
    #[RequiresRole(Role::Viewer)]
    public function history(ObservationHistoryRequest $request, string $code, string $event, EventHistory $history): ObservationHistoryData
    {
        $access = $this->access($request);

        return $history->for($this->events->find($access->incident, $event), $this->principal($request), $request->integer('limit', 50), $request->has('cursor') ? $request->integer('cursor') : null);
    }
}
