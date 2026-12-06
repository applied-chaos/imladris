<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\FindingDetailData;
use App\Data\FindingListData;
use App\Data\StaleFinding;
use App\Filters\FilterException;
use App\Findings\Finding;
use App\Findings\FindingPresenter;
use App\Findings\Findings;
use App\Findings\SupportFilter;
use App\Http\Access\RequiresRole;
use App\Http\Requests\FindingListRequest;
use App\Http\Requests\StoreFindingRequest;
use App\Http\Requests\UpdateFindingRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FindingController extends Controller
{
    public function __construct(private readonly Findings $findings, private readonly FindingPresenter $presenter) {}

    /**
     * An Incident's Findings, most recently changed first, with how well each is supported. `support=unsupported` lists those whose chains do not all end in Evidence. `filter` takes the shared `field:value` grammar (state, author, import, tlp, pap, created, updated, confidence, support, tag, highlighted; `-` negates; bare words match code and statement); counts cover every Finding.
     */
    #[Response(200, 'Findings and counts per support filter', type: 'FindingListData')]
    #[RequiresRole(Role::Viewer)]
    public function index(FindingListRequest $request, string $code): FindingListData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);

        try {
            return $this->presenter->list($access->incident, $principal, $request->enum('support', SupportFilter::class) ?? SupportFilter::All, $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
    }

    /**
     * State a Finding, optionally citing Evidence (EV-), Relationships (RL-), Verdicts (VD-), Reference Links (LK-) and other Findings (FD-). Pending or failed Evidence is refused. Agents' Findings start `proposed`.
     */
    #[Response(201, 'The Finding with its support', type: 'FindingDetailData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreFindingRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $finding = $this->findings->record($access->incident, $request->statement(), $request->narrative(), $request->confidence(), $request->citations(), $principal);

        return response()->json($this->presenter->detail($access->incident, $finding, $principal), 201);
    }

    /**
     * A Finding with its Citations, support chain and the Findings that cite it.
     */
    #[Response(200, 'The Finding with its support', type: 'FindingDetailData')]
    public function show(Request $request, string $code, string $finding): FindingDetailData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->presenter->detail($access->incident, $this->findings->find($access->incident, $finding), $principal);
    }

    /**
     * Change the statement, narrative or Confidence; send the `version` you read. `confidence: null` clears it.
     */
    #[Response(200, 'The updated Finding with its support', type: 'FindingDetailData')]
    #[Response(409, 'Stale version; the body carries the current Finding', type: StaleFinding::class)]
    #[RequiresRole(Role::Analyst)]
    public function update(UpdateFindingRequest $request, string $code, string $finding): FindingDetailData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->findings->find($access->incident, $finding);

        $changed = $this->findings->edit($item, $request->integer('version'), $request->changes(), $principal);

        return $this->presenter->detail($access->incident, $changed, $principal);
    }

    /**
     * Remove a Finding recorded in error; it and its Citations stay in the history. Send `?version=`. Refused while another Finding cites it.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version (body carries the current Finding) or cited by another Finding', type: StaleFinding::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $finding): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->findings->find($access->incident, $finding);

        $this->findings->delete($item, $request->integer('version'), $principal);

        return response()->noContent();
    }
}
