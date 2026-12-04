<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ObservationData;
use App\Data\ObservationDetailData;
use App\Data\ObservationHistoryData;
use App\Data\StaleObservation;
use App\Http\Requests\StoreObservationRequest;
use App\Http\Requests\UpdateObservationRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\History;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ObservationController extends Controller
{
    public function __construct(private readonly Observations $observations, private readonly ObservationPresenter $presenter) {}

    /**
     * An Incident's Observations in the order they were recorded; Merge tombstones are left out.
     *
     * @return list<ObservationData>
     */
    #[Response(200, 'Observations, oldest first', type: 'list<ObservationData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $request->validate([
            'kind' => ['sometimes', Rule::enum(Kind::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $search = trim($request->string('q')->toString());

        $items = Observation::query()->live()->where('incident_id', $access->incident->id)
            ->when($request->enum('kind', Kind::class) !== null, static fn ($q) => $q->where('kind', $request->enum('kind', Kind::class)))
            ->when($search !== '', static function ($q) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where(static fn ($w) => $w->whereRaw('lower(code) like ?', [$like])
                    ->orWhereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(natural_key) like ?', [$like]));
            })
            ->orderBy('position')->get();

        return $this->presenter->observations($items);
    }

    /**
     * Record something seen in this Incident. Natural keys are unique within the Incident. Agents' Observations start `proposed`.
     */
    #[Response(201, 'The recorded Observation', type: 'ObservationData')]
    public function store(StoreObservationRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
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
    #[Response(409, 'Stale version, a key already recorded or a merged Observation; a stale body carries the current Observation', type: 'StaleObservation')]
    public function update(UpdateObservationRequest $request, string $code, string $observation): ObservationData|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $item = $this->observations->find($access->incident, $observation, tombstones: true);

        try {
            $changed = $this->observations->edit($access->incident, $item, $request->integer('version'), $request->changes(), $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Observation);

            return response()->json(new StaleObservation($stale->getMessage(), $this->presenter->observation($current)), 409);
        }

        return $this->presenter->observation($changed);
    }

    /**
     * Audit log rows for this Observation and the Relationships, Citations and Merges that touch it, newest first.
     */
    #[Response(200, 'A page of history', type: 'ObservationHistoryData')]
    public function history(Request $request, string $code, string $observation, History $history): ObservationHistoryData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:200'], 'cursor' => ['sometimes', 'integer', 'min:1']]);
        $item = $this->observations->find($access->incident, $observation, tombstones: true);

        return $history->for($item, $principal, $request->integer('limit', 50), $request->has('cursor') ? $request->integer('cursor') : null);
    }
}
