<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ManagedTagData;
use App\Data\StaleTag;
use App\Data\TagRemovedData;
use App\Http\Access\RequiresRole;
use App\Http\Requests\ApplyTagRequest;
use App\Http\Requests\UpdateTagRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\Observations;
use App\Tags\TagCatalogue;
use App\Tags\Tags;
use App\Timeline\Events;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TagController extends Controller
{
    public function __construct(private readonly Tags $tags, private readonly TagCatalogue $catalogue, private readonly Events $events, private readonly Observations $observations) {}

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

    /**
     * One Tag by name: the system Tag, else the Incident's own.
     */
    #[Response(200, 'The Tag', type: 'ManagedTagData')]
    #[RequiresRole(Role::Viewer)]
    public function show(Request $request, string $code, string $name): ManagedTagData
    {
        return $this->catalogue->find($this->access($request)->incident, $name);
    }

    /**
     * Create an Incident-local Tag. A name held by a system-wide or local Tag, or a Verdict value, is refused.
     */
    #[Response(201, 'The Tag', type: 'ManagedTagData')]
    #[RequiresRole(Role::Analyst)]
    public function store(ApplyTagRequest $request, string $code): JsonResponse
    {
        return response()->json($this->catalogue->createLocal($this->access($request)->incident, $request->name(), $request->colour(), $this->principal($request)), 201);
    }

    /**
     * Rename or recolour (`color: null` clears) an Incident-local Tag (Lead). System-wide Tags are managed by Admins.
     */
    #[Response(200, 'The Tag', type: 'ManagedTagData')]
    #[Response(409, 'Stale version; the body carries the current Tag', type: StaleTag::class)]
    #[RequiresRole(Role::Lead, human: true)]
    public function update(UpdateTagRequest $request, string $code, string $name): ManagedTagData
    {
        return $this->catalogue->updateLocal($this->access($request)->incident, $name, $request->integer('version'), $request->changes(), $this->principal($request));
    }

    /**
     * Delete an Incident-local Tag and remove it from every record carrying it (Lead). Send `?version=`.
     */
    #[Response(200, 'Deleted', type: 'TagRemovedData')]
    #[Response(409, 'Stale version; the body carries the current Tag', type: StaleTag::class)]
    #[RequiresRole(Role::Lead, human: true)]
    public function destroy(VersionRequest $request, string $code, string $name): TagRemovedData
    {
        return new TagRemovedData($this->catalogue->deleteLocal($this->access($request)->incident, $name, $request->integer('version'), $this->principal($request)));
    }
}
