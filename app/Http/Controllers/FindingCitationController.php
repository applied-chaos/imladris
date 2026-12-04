<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\StaleFindingCitation;
use App\Findings\FindingPresenter;
use App\Findings\Findings;
use App\Http\Requests\CiteFindingRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FindingCitationController extends Controller
{
    public function __construct(private readonly Findings $findings, private readonly FindingPresenter $presenter) {}

    /**
     * Cite Evidence (EV-), a Relationship (RL-), Verdict (VD-), Reference Link (LK-) or another Finding (FD-) with a Stance, locator and excerpt. Pending or failed Evidence and citing the Finding itself are refused; citing the same record twice is a conflict.
     */
    #[Response(201, 'The Citation', type: 'FindingCitationData')]
    public function store(CiteFindingRequest $request, string $code, string $finding): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $item = $this->findings->find($access->incident, $finding);
        $id = $this->findings->cite($access->incident, $item, $request->citation(), $principal);

        return response()->json($this->presenter->citation($access->incident, $item, $id, $principal), 201);
    }

    /**
     * Withdraw a Citation added in error; it stays in the history. Send the Citation's `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version; the body carries the current Citation', type: 'StaleFindingCitation')]
    public function destroy(Request $request, string $code, string $finding, string $citation): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $item = $this->findings->find($access->incident, $finding);

        try {
            $this->findings->uncite($item, $citation, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            return response()->json(new StaleFindingCitation($stale->getMessage(), $this->presenter->citation($access->incident, $item, $stale->current->id, $principal)), 409);
        }

        return response()->noContent();
    }
}
