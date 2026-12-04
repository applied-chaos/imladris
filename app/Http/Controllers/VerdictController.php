<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Data\StaleVerdict;
use App\Data\VerdictData;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Http\Requests\StoreVerdictRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Observations\Verdict;
use App\Observations\VerdictPresenter;
use App\Observations\Verdicts;
use App\Observations\VerdictValue;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
    public function store(StoreVerdictRequest $request, string $code, string $observation): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $target = $this->observations->find($access->incident, $observation);
        $verdict = $this->verdicts->record($access->incident, $target, $request->value(), $request->filled('confidence') ? $request->integer('confidence') : null, $request->citations(), $principal);

        return response()->json($this->views->verdicts([$verdict], $principal)[0], 201);
    }

    /**
     * An Incident's Verdicts in code order, optionally for one Observation, value or Review State.
     *
     * @return list<VerdictData>
     */
    #[Response(200, 'Verdicts', type: 'list<VerdictData>')]
    public function index(Request $request, string $code): array
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate([
            'observation' => ['sometimes', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'verdict' => ['sometimes', Rule::enum(VerdictValue::class)],
            'review_state' => ['sometimes', Rule::enum(ReviewState::class)],
        ]);
        $observation = $request->has('observation') ? $this->observations->find($access->incident, $request->string('observation')->toString(), tombstones: true) : null;

        $items = Verdict::query()->where('incident_id', $access->incident->id)
            ->when($observation !== null, static fn ($q) => $q->where('observation_id', $observation?->id))
            ->when($request->has('verdict'), static fn ($q) => $q->where('verdict', $request->string('verdict')->toString()))
            ->when($request->has('review_state'), static fn ($q) => $q->where('review_state', $request->string('review_state')->toString()))
            ->orderBy('code')->get();

        return $this->views->verdicts(array_values($items->all()), $principal);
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
    #[Response(409, 'Stale version; the body carries the current Verdict', type: 'StaleVerdict')]
    public function destroy(Request $request, string $code, string $claim): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $verdict = $this->verdicts->find($access->incident, $claim);

        try {
            $this->verdicts->withdraw($verdict, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Verdict);

            return response()->json(new StaleVerdict($stale->getMessage(), $this->views->verdicts([$current], $principal)[0]), 409);
        }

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
