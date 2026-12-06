<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Data\StaleVerdict;
use App\Data\VerdictData;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Http\Requests\StoreVerdictRequest;
use App\Http\Requests\VerdictListRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Observations\Verdict;
use App\Observations\VerdictFilters;
use App\Observations\VerdictPresenter;
use App\Observations\Verdicts;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VerdictController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly Verdicts $verdicts,
        private readonly Observations $observations,
        private readonly VerdictPresenter $views,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    /**
     * Declare an Observation malicious, suspicious, benign or unknown. A Verdict is a claim: it needs a supporting Citation of registered Evidence, and an Agent's starts `proposed` (ADR 0003, 0006).
     */
    #[Response(201, 'The recorded Verdict', type: 'VerdictData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreVerdictRequest $request, string $code, string $observation): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $target = $this->observations->find($access->incident, $observation);
        $verdict = $this->verdicts->record($access->incident, $target, $request->value(), $request->filled('confidence') ? $request->integer('confidence') : null, $request->citations(), $principal);

        return response()->json($this->views->verdicts([$verdict], $principal)[0], 201);
    }

    /**
     * An Incident's Verdicts in code order, optionally for one Observation, value or Review State. `filter` takes the shared
     * `field:value` grammar (verdict, observation, state, author, tag, category, highlighted; `-` negates; bare words are text).
     *
     * @return list<VerdictData>
     */
    #[Response(200, 'Verdicts', type: 'list<VerdictData>')]
    #[RequiresRole(Role::Viewer)]
    public function index(VerdictListRequest $request, string $code): array
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $observation = $request->has('observation') ? $this->observations->find($access->incident, $request->string('observation')->toString(), tombstones: true) : null;

        $query = Verdict::query()->where('incident_id', $access->incident->id)
            ->when($observation !== null, static fn ($q) => $q->where('observation_id', $observation?->id))
            ->when($request->has('verdict'), static fn ($q) => $q->where('verdict', $request->string('verdict')->toString()))
            ->when($request->has('review_state'), static fn ($q) => $q->where('review_state', $request->string('review_state')->toString()))
            ->orderBy('code');
        try {
            VerdictFilters::registry()->apply($query, $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }

        return $this->views->verdicts(array_values($query->get()->all()), $principal);
    }

    /**
     * One Verdict with its Citations.
     */
    #[Response(200, 'The Verdict', type: 'VerdictData')]
    public function show(Request $request, string $code, string $claim): VerdictData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->views->verdicts([$this->verdicts->find($access->incident, $claim)], $principal)[0];
    }

    /**
     * Withdraw a Verdict recorded in error, with its Citations; it stays in the audit log. Send its `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version; the body carries the current Verdict', type: StaleVerdict::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $claim): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $verdict = $this->verdicts->find($access->incident, $claim);

        $this->verdicts->withdraw($verdict, $request->integer('version'), $principal);

        return response()->noContent();
    }

    protected function claimType(): ClaimType
    {
        return ClaimType::Verdict;
    }

    protected function claim(Incident $incident, string $code): Verdict
    {
        return $this->verdicts->find($incident, $code);
    }
}
