<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\StaleCitation;
use App\Http\Requests\CiteRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Records\StaleRecord;
use App\Timeline\Events;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EventCitationController extends Controller
{
    public function __construct(private readonly Events $events, private readonly ObservationPresenter $presenter) {}

    /**
     * Cite registered Evidence for an Event. Pending or failed Evidence is refused.
     */
    #[Response(201, 'The Citation', type: 'CitationData')]
    public function store(CiteRequest $request, string $code, string $event): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $citation = $this->events->cite($access->incident, $this->events->find($access->incident, $event), $request->citation(), $principal);

        return response()->json($this->presenter->citation($citation, $principal), 201);
    }

    /**
     * Withdraw a Citation added in error; it stays in the history. Send the Citation's `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version; the body carries the current Citation', type: 'StaleCitation')]
    public function destroy(Request $request, string $code, string $event, string $citation): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $item = $this->events->find($access->incident, $event);
        $found = Citation::query()->on(ClaimType::Event, $item->id)->whereKey($citation)->first() ?? throw new NotFoundHttpException('Citation not found');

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
