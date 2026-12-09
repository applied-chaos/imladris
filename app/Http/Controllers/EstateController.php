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
     * Every Entity (merged ones as their target), by reference, with its four dimensions (latest accepted, reviewed State Assertion, else `unknown`; waiting proposals in `pending`) and `vulnerabilities` counts.
     * Filters: `incident`, `kind`, `q`, `pending=1`, `vulnerable=1`, and a dimension value (`compromise=confirmed`).
     */
    #[Response(200, 'A page of Entities with their state', type: 'EstatePage')]
    #[Response(403, 'Needs entity.read on some Incident, or the named Incident is not readable')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(EstateRequest $request): EstatePage
    {
        return EstateOverview::for($this->principal($request), $request->filter(), $this->entities)->page($request);
    }
}
