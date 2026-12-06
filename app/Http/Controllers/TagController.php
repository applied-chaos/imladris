<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Access\RequiresRole;
use App\Http\Requests\ApplyTagRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\Observations;
use App\Tags\Tags;
use App\Timeline\Events;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TagController extends Controller
{
    public function __construct(private readonly Tags $tags, private readonly Events $events, private readonly Observations $observations) {}

    /**
     * List the Tags available in the Incident.
     */
    #[Response(200, 'The Tags', type: 'list<TagData>')]
    public function index(Request $request, string $code): JsonResponse
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return response()->json($this->tags->available($access->incident));
    }

    /**
     * Tag an Event; an unknown name creates an Incident-local Tag. Verdict-value names are refused.
     */
    #[Response(200, 'The Event\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function tagEvent(ApplyTagRequest $request, string $code, string $event): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->apply($access->incident, $this->events->find($access->incident, $event), $request->name(), $request->colour(), $this->principal($request)));
    }

    /**
     * Untag an Event.
     */
    #[Response(200, 'The Event\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function untagEvent(Request $request, string $code, string $event, string $name): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->remove($access->incident, $this->events->find($access->incident, $event), $name, $this->principal($request)));
    }

    /**
     * Tag an Observation; an unknown name creates an Incident-local Tag. Verdict-value names are refused.
     */
    #[Response(200, 'The Observation\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function tagObservation(ApplyTagRequest $request, string $code, string $observation): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->apply($access->incident, $this->observations->find($access->incident, $observation), $request->name(), $request->colour(), $this->principal($request)));
    }

    /**
     * Untag an Observation.
     */
    #[Response(200, 'The Observation\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function untagObservation(Request $request, string $code, string $observation, string $name): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->remove($access->incident, $this->observations->find($access->incident, $observation), $name, $this->principal($request)));
    }
}
