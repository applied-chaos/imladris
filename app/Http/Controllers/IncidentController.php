<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\IncidentData;
use App\Data\IncidentPage;
use App\Http\Access\RequiresAdmin;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Requests\CreateIncidentRequest;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IncidentController extends Controller
{
    /**
     * The Incidents you may see, ordered by reference: all of them for an Administrator, else those you hold a Role on
     * (directly or through an ancestor). `roles` and `capabilities` are yours on each.
     */
    #[Response(200, 'A page of Incidents', type: 'IncidentPage')]
    public function index(Request $request): IncidentPage
    {
        $standing = Standing::of($this->principal($request));
        $page = CursorPage::of(
            Incident::query()->visibleTo($this->principal($request))->with('parent')->orderBy('reference_number'),
            $request,
            static fn (Incident $incident): IncidentData => IncidentData::fromIncident($incident, $standing),
        );

        return new IncidentPage($page['data'], $page['next_cursor']);
    }

    /**
     * Create a top-level Incident (Administrator only). It gives no one a Role: grant one next.
     */
    #[Response(201, 'The Incident', type: 'IncidentData')]
    #[Response(403, 'Requires an Administrator')]
    #[RequiresAdmin]
    public function store(CreateIncidentRequest $request): JsonResponse
    {
        return $this->created($request, null);
    }

    /**
     * Create a sub-incident of `{incident}` (`incident.create`: Investigators), at any depth.
     */
    #[Response(201, 'The sub-incident', type: 'IncidentData')]
    #[Response(403, 'Needs incident.create on the parent Incident')]
    #[RequiresCapability(Capability::IncidentCreate)]
    public function storeSub(CreateIncidentRequest $request, string $incident): JsonResponse
    {
        return $this->created($request, $this->incident($request));
    }

    /**
     * One Incident by UUID or reference (`INC-1`).
     */
    #[Response(200, 'The Incident', type: 'IncidentData')]
    #[Response(403, 'Needs incident.view on the Incident')]
    #[RequiresCapability(Capability::IncidentView)]
    public function show(Request $request, string $incident): IncidentData
    {
        return IncidentData::fromIncident($this->incident($request)->loadMissing('parent'), Standing::of($this->principal($request)));
    }

    private function created(CreateIncidentRequest $request, ?Incident $parent): JsonResponse
    {
        $incident = Incident::query()->create([
            'parent_id' => $parent?->id,
            'title' => $request->title(),
            'summary' => $request->summary(),
            'author_id' => $this->principal($request)->id,
        ]);

        return response()->json(IncidentData::fromIncident($incident->load('parent'), Standing::of($this->principal($request))), 201);
    }
}
