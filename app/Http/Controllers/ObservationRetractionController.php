<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\RetractionData;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Purges\Frozen;
use App\Http\Requests\RetractObservationRequest;
use App\Incidents\Capability;
use App\Observations\Observation;
use App\Observations\ObservationRetractions;
use App\Observations\ObservationVisibility;
use App\Revisions\RevisionContext;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Withdrawing an Observation found to be wrong (ADR 0045). The Observation itself is never changed. */
final class ObservationRetractionController extends Controller
{
    public function __construct(private readonly ObservationRetractions $retractions) {}

    /**
     * Retract an Observation: `{reason, replaced_by?}` where `replaced_by` is the reference of the Observation that replaces
     * it. The Observation stays on record and still counts as stored, so resubmitting its content finds it. 201 when
     * retracted now, 200 when the same retraction was already recorded, 409 `observation.already_retracted` when it was
     * retracted differently.
     */
    #[Response(201, 'Retracted', type: 'RetractionData')]
    #[Response(200, 'Already retracted the same way', type: 'RetractionData')]
    #[Response(403, 'Needs observation.retract on the Incident')]
    #[Response(404, 'No such Observation on the Incident, or one citing Evidence the caller may not see')]
    #[Response(409, 'Already retracted with another reason or replacement')]
    #[Response(410, 'The Observation is purged or being purged')]
    #[Response(422, 'No reason, or the replacement is not a live Observation of the Incident')]
    #[RequiresCapability(Capability::ObservationRetract)]
    public function store(RetractObservationRequest $request, string $incident, string $observation): JsonResponse
    {
        $visibility = ObservationVisibility::of($this->principal($request));
        $on = $this->incident($request);
        $target = $visibility->scope(Observation::query())->where('observations.incident_id', $on->id)->whereIdOrReference($observation)->first() ?? throw new NotFoundHttpException;
        if (Frozen::observation($target)) {
            throw new ApiException(410, 'observation.purged', "{$target->reference} is purged or being purged and takes no more changes.");
        }

        $replacement = null;
        if ($request->replacedBy() !== null) {
            $replacement = Observation::query()->where('incident_id', $on->id)->whereIdOrReference($request->replacedBy())->first();
            if ($replacement === null || Frozen::observation($replacement)) {
                throw new ApiException(422, 'validation.failed', 'No such Observation on this Incident.', ['replaced_by' => ['No such Observation on this Incident.']]);
            }
        }

        [$created, $retraction] = $this->retractions->retract($target, $request->reason(), $replacement, RevisionContext::forRequest($request, null));

        return response()->json(RetractionData::fromRetraction($retraction->load(['observation', 'replacement', 'retractor'])), $created ? 201 : 200);
    }
}
