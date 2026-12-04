<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\MergePreviewData;
use App\Data\MergeRecordData;
use App\Data\StaleObservation;
use App\Http\Requests\MergeObservationRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\Merge\ObservationMerger;
use App\Observations\Observation;
use App\Observations\ObservationMerge;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MergeController extends Controller
{
    public function __construct(
        private readonly Observations $observations,
        private readonly ObservationMerger $merger,
        private readonly ObservationPresenter $presenter,
    ) {}

    /**
     * Compare two Observations of one kind and count what a Merge of this one into `into` would move. Records nothing.
     */
    #[Response(200, 'The fields, what moves and which moving claims are still proposed', type: 'MergePreviewData')]
    public function preview(Request $request, string $code, string $observation): MergePreviewData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate(['into' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/']]);
        $absorbed = $this->observations->find($access->incident, $observation);
        $survivor = $this->survivor($access->incident, $request->string('into')->toString());

        return $this->presenter->preview($absorbed, $survivor, $this->merger->preview($access->incident, $absorbed, $survivor, $principal));
    }

    /**
     * Merge this Observation into another. Send `version` of this Observation and `into_version` of the survivor, as read in the preview: record `duplicate-of` with Citations, move its Relationships, Citations and dependants to the survivor and leave a tombstone. Reversible. People only: an Agent cannot conclude that two records are one.
     */
    #[Response(201, 'The Merge', type: 'MergeData')]
    #[Response(409, 'Stale version of this Observation (`version`) or the survivor (`into_version`), or one already merged; a stale body carries the current Observation', type: 'StaleObservation')]
    public function store(MergeObservationRequest $request, string $code, string $observation): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Analyst);
        $absorbed = $this->observations->find($access->incident, $observation);
        $survivor = $this->survivor($access->incident, $request->string('into')->toString());
        $moves = $this->merger->preview($access->incident, $absorbed, $survivor, $principal)->moves;

        try {
            $merge = $this->merger->merge(
                $access->incident,
                $absorbed,
                $request->integer('version'),
                $survivor,
                $request->integer('into_version'),
                $request->resolutions(),
                $request->citations(),
                $principal,
            );
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Observation);

            return response()->json(new StaleObservation($stale->getMessage(), $this->presenter->observation($current)), 409);
        }

        return response()->json($this->presenter->merged($merge, $absorbed, $survivor->refresh(), $moves, $principal), 201);
    }

    /**
     * The Merges this Observation took part in, as survivor or absorbed, newest first.
     *
     * @return list<MergeRecordData>
     */
    #[Response(200, 'Merges', type: 'list<MergeRecordData>')]
    public function index(Request $request, string $code, string $observation): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $item = $this->observations->find($access->incident, $observation, tombstones: true);

        return $this->presenter->mergeRecords(ObservationMerge::query()->where('incident_id', $access->incident->id)
            ->where(static fn ($q) => $q->where('survivor_id', $item->id)->orWhere('absorbed_id', $item->id))
            ->orderByDesc('position')->get());
    }

    /**
     * Reverse a Merge: restore the absorbed Observation and everything that moved. People only. Refused once reversed, or while a later Merge of the survivor stands.
     */
    #[Response(200, 'The reversed Merge', type: 'MergeRecordData')]
    public function reverse(Request $request, string $code, string $merge): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Analyst);
        $record = ObservationMerge::query()->where('incident_id', $access->incident->id)->whereKey($merge)->first()
            ?? throw new NotFoundHttpException('Merge not found');

        return response()->json($this->presenter->mergeRecords([$this->merger->reverse($access->incident, $record, $principal)])[0]);
    }

    private function survivor(Incident $incident, string $code): Observation
    {
        try {
            return $this->observations->find($incident, $code);
        } catch (NotFoundHttpException) {
            throw ValidationException::withMessages(['into' => ["{$code} is not an Observation in this Incident."]]);
        }
    }
}
