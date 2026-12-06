<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ObservationData;
use App\Data\ObservationDetailData;
use App\Data\ObservationHistoryData;
use App\Data\StaleObservation;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Requests\ObservationHistoryRequest;
use App\Http\Requests\ObservationListRequest;
use App\Http\Requests\StoreObservationRequest;
use App\Http\Requests\UpdateObservationRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\History;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationFilters;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ObservationController extends Controller
{
    public function __construct(private readonly Observations $observations, private readonly ObservationPresenter $presenter) {}

    /**
     * An Incident's Observations in the order they were recorded; Merge tombstones are left out unless
     * `merged:include|only`. `filter` takes the shared `field:value` grammar (kind, state, author, import, tlp, pap, created, updated,
     * cited, attr, ip, verdict, related, on, seen, merged, cve, cvss, kev; `-` negates; bare words are text),
     * `limit` and `offset` page the result, and the `X-Total-Count` header gives the match count before paging.
     */
    #[Response(200, 'Observations, oldest first', type: 'list<ObservationData>')]
    #[RequiresRole(Role::Viewer)]
    public function index(ObservationListRequest $request, string $code): JsonResponse
    {
        $access = $this->access($request);
        $search = trim($request->string('q')->toString());
        $registry = ObservationFilters::registry();

        $query = Observation::query()->where('incident_id', $access->incident->id)
            ->when(ObservationFilters::hidesMerged($request->string('filter')->toString()), static fn ($q) => $q->live())
            ->when($request->enum('kind', Kind::class) !== null, static fn ($q) => $q->where('kind', $request->enum('kind', Kind::class)))
            ->when($search !== '', static fn ($q) => $registry->text($q, $search));
        try {
            $registry->apply($query, $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
        $total = (clone $query)->count();
        $query->orderBy('position');
        if ($request->has('limit')) {
            $query->limit($request->integer('limit'));
        }
        $items = $query->offset($request->integer('offset'))->get();

        return response()->json($this->presenter->observations($items), 200, ['X-Total-Count' => $total]);
    }

    /**
     * Record something seen in this Incident. Natural keys are unique within the Incident. Agents' Observations start `proposed`.
     */
    #[Response(201, 'The recorded Observation', type: 'ObservationData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreObservationRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $observation = $this->observations->record($access->incident, $request->kind(), $request->observationAttributes(), $principal);

        return response()->json($this->presenter->observation($observation), 201);
    }

    /**
     * One Observation with the Relationships that start or end at it, including a Merge tombstone (which names its survivor).
     */
    #[Response(200, 'The Observation with its Relationships and Citations', type: 'ObservationDetailData')]
    public function show(Request $request, string $code, string $observation): ObservationDetailData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->presenter->detail($this->observations->find($access->incident, $observation, tombstones: true), $principal);
    }

    /**
     * Change an Observation's attributes; send the `version` you read. Earlier values stay in the history. A merged Observation cannot be edited.
     */
    #[Response(200, 'The updated Observation', type: 'ObservationData')]
    #[Response(409, 'Stale version, a key already recorded or a merged Observation; a stale body carries the current Observation', type: StaleObservation::class)]
    #[RequiresRole(Role::Analyst)]
    public function update(UpdateObservationRequest $request, string $code, string $observation): ObservationData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->observations->find($access->incident, $observation, tombstones: true);

        $changed = $this->observations->edit($access->incident, $item, $request->integer('version'), $request->changes(), $principal);

        return $this->presenter->observation($changed);
    }

    /**
     * Audit log rows for this Observation and the Relationships, Citations and Merges that touch it, newest first.
     */
    #[Response(200, 'A page of history', type: 'ObservationHistoryData')]
    #[RequiresRole(Role::Viewer)]
    public function history(ObservationHistoryRequest $request, string $code, string $observation, History $history): ObservationHistoryData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->observations->find($access->incident, $observation, tombstones: true);

        return $history->for($item, $principal, $request->integer('limit', 50), $request->has('cursor') ? $request->integer('cursor') : null);
    }
}
