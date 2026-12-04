<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\StaleFindingCitation;
use App\Findings\FindingPresenter;
use App\Findings\Findings;
use App\Http\Access\RequiresRole;
use App\Http\Requests\CiteFindingRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class FindingCitationController extends Controller
{
    public function __construct(private readonly Findings $findings, private readonly FindingPresenter $presenter) {}

    /**
     * Cite Evidence (EV-), a Relationship (RL-), Verdict (VD-), Reference Link (LK-) or another Finding (FD-) with a Stance, locator and excerpt. Pending or failed Evidence and citing the Finding itself are refused; citing the same record twice is a conflict.
     */
    #[Response(201, 'The Citation', type: 'FindingCitationData')]
    #[RequiresRole(Role::Analyst)]
    public function store(CiteFindingRequest $request, string $code, string $finding): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->findings->find($access->incident, $finding);
        $id = $this->findings->cite($access->incident, $item, $request->citation(), $principal);

        return response()->json($this->presenter->citation($access->incident, $item, $id, $principal), 201);
    }

    /**
     * Withdraw a Citation added in error; it stays in the history. Send the Citation's `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version; the body carries the current Citation', type: StaleFindingCitation::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $finding, string $citation): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->findings->find($access->incident, $finding);

        $this->findings->uncite($item, $citation, $request->integer('version'), $principal);

        return response()->noContent();
    }
}
