<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Data\StaleCitation;
use App\Http\Requests\CiteRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ObservationCitationController extends Controller
{
    public function __construct(private readonly Observations $observations, private readonly Citations $citations, private readonly ObservationPresenter $presenter) {}

    /**
     * Cite registered Evidence for the Observation itself, for example the Evidence behind an Exposure. Pending or failed Evidence is refused.
     */
    #[Response(201, 'The Citation', type: 'CitationData')]
    public function store(CiteRequest $request, string $code, string $observation): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $item = $this->observations->find($access->incident, $observation);
        $citation = $this->citations->add($access->incident, ClaimType::Observation, $item->id, $request->citation(), $principal);

        return response()->json($this->presenter->citation($citation, $principal), 201);
    }

    /**
     * Withdraw a Citation added in error; it stays in the history. Send the Citation's `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version; the body carries the current Citation', type: 'StaleCitation')]
    public function destroy(Request $request, string $code, string $observation, string $citation): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $item = $this->observations->find($access->incident, $observation);
        $found = Citation::query()->on(ClaimType::Observation, $item->id)->whereKey($citation)->first()
            ?? throw new NotFoundHttpException('Citation not found');

        try {
            $found->tombstone($request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Citation);

            return response()->json(new StaleCitation($stale->getMessage(), $this->presenter->citation($current, $principal)), 409);
        }

        return response()->noContent();
    }
}
