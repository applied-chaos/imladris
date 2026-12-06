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

/** Tags on Events and Observations (ADR 0036); tagging is an annotation, so the tagged record's version never moves. */
final class TagController extends Controller
{
    public function __construct(private readonly Tags $tags, private readonly Events $events, private readonly Observations $observations) {}

    /**
     * Every Tag a record of this Incident may take: system-wide and Incident-local, by name.
     */
    #[Response(200, 'The Tags', type: 'list<TagData>')]
    public function index(Request $request, string $code): JsonResponse
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return response()->json($this->tags->available($access->incident));
    }

    /**
     * Put a Tag on an Event; an unknown name creates an Incident-local Tag (with the optional `color`). Applying a Tag already on it changes nothing. Names equal to a Verdict value are refused.
     */
    #[Response(200, 'The Event\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function tagEvent(ApplyTagRequest $request, string $code, string $event): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->apply($access->incident, $this->events->find($access->incident, $event), $request->name(), $request->colour(), $this->principal($request)));
    }

    /**
     * Take a Tag off an Event; one that is not on it is a no-op.
     */
    #[Response(200, 'The Event\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function untagEvent(Request $request, string $code, string $event, string $name): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->remove($access->incident, $this->events->find($access->incident, $event), $name, $this->principal($request)));
    }

    /**
     * Put a Tag on an Observation; an unknown name creates an Incident-local Tag (with the optional `color`). Merged-away Observations cannot be tagged.
     */
    #[Response(200, 'The Observation\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function tagObservation(ApplyTagRequest $request, string $code, string $observation): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->apply($access->incident, $this->observations->find($access->incident, $observation), $request->name(), $request->colour(), $this->principal($request)));
    }

    /**
     * Take a Tag off an Observation; one that is not on it is a no-op.
     */
    #[Response(200, 'The Observation\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function untagObservation(Request $request, string $code, string $observation, string $name): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->tags->remove($access->incident, $this->observations->find($access->incident, $observation), $name, $this->principal($request)));
    }
}
