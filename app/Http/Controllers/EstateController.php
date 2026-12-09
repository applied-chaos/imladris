<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\EstatePage;
use App\Entities\Entities;
use App\Estate\EstateOverview;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Requests\EstateRequest;
use App\Incidents\Capability;
use Dedoc\Scramble\Attributes\Response;

/** The Estate overview (ADR 0045, FR-12): every Entity and what the accepted State Assertions say about it. */
final class EstateController extends Controller
{
    public function __construct(private readonly Entities $entities) {}

    /**
     * Every Entity (merged ones appear as the Entity they were merged into), ordered by reference, with the four dimensions and `vulnerabilities`, the counts of its Vulnerability Instances (exposed, exploitation, remediation) read the same way. Dimensions:
     * compromise, containment, remediation and coverage. A dimension reads the latest accepted and reviewed State Assertion, else
     * `unknown`; proposals waiting for review are listed apart in `pending`. Only State Assertions in Incidents you hold
     * `assertion.read` on count; `incident` narrows to one. Filters: `kind`, `q`, `pending=1`, `vulnerable=1` (only Entities with a Vulnerability Instance), and a dimension name with a value
     * (`compromise=confirmed`, `coverage=unknown`). Propose a State Assertion with `POST /incidents/{incident}/assertions`, type `entity_state`.
     */
    #[Response(200, 'A page of Entities with their state', type: 'EstatePage')]
    #[Response(403, 'Needs entity.read on some Incident, or the named Incident is not readable')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(EstateRequest $request): EstatePage
    {
        return EstateOverview::for($this->principal($request), $request->filter(), $this->entities)->page($request);
    }
}
