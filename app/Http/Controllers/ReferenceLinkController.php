<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Data\ReferenceLinkData;
use App\Data\StaleReferenceLink;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Http\Requests\StoreReferenceLinkRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Records\StaleRecord;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinkPresenter;
use App\ReferenceData\ReferenceLinks;
use App\Timeline\Event;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ReferenceLinkController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly ReferenceLinks $links,
        private readonly Observations $observations,
        private readonly ReferenceItems $items,
        private readonly ReferenceLinkPresenter $views,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    /**
     * Record that a Threat Actor is `attributed-to` an Intrusion Set or `uses` an Attack Pattern. A claim with its own Confidence, Citations and Review State; an Agent's starts `proposed`.
     */
    #[Response(201, 'The recorded link', type: 'ReferenceLinkData')]
    public function store(StoreReferenceLinkRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);

        $link = $this->links->record(
            $access->incident,
            $request->type(),
            $request->string('source')->toString(),
            $request->string('reference')->toString(),
            $request->filled('confidence') ? $request->integer('confidence') : null,
            $request->string('description')->toString(),
            $request->citations(),
            $principal,
        );

        return response()->json($this->views->links([$link], $principal)[0], 201);
    }

    /**
     * An Incident's links to Reference Data in code order, optionally for one source record or one Reference Data item (REF- code or ATT&CK id).
     *
     * @return list<ReferenceLinkData>
     */
    #[Response(200, 'Links', type: 'list<ReferenceLinkData>')]
    public function index(Request $request, string $code): array
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate(['source' => ['sometimes', 'string', 'regex:/^([A-Z]{2}|EVT)-\d+$/'], 'reference' => ['sometimes', 'string', 'max:64']]);

        try {
            $wanted = $request->string('source')->toString();
            $source = ! $request->has('source') ? null : (str_starts_with($wanted, 'EVT-')
                ? Event::query()->where('incident_id', $access->incident->id)->where('code', $wanted)->first() ?? throw new NotFoundHttpException("{$wanted} is not an Event in this Incident.")
                : $this->observations->find($access->incident, $wanted, tombstones: true));
        } catch (NotFoundHttpException $missing) {
            throw ValidationException::withMessages(['source' => [$missing->getMessage()]]);
        }
        try {
            $reference = $request->has('reference') ? $this->items->find($request->string('reference')->toString()) : null;
        } catch (NotFoundHttpException $missing) {
            throw ValidationException::withMessages(['reference' => [$missing->getMessage()]]);
        }

        $items = ReferenceLink::query()->where('incident_id', $access->incident->id)
            ->when($source !== null, static fn ($q) => $q->where('source_id', $source?->id))
            ->when($reference !== null, static fn ($q) => $q->where('reference_id', $reference?->id))
            ->orderBy('code')->get();

        return $this->views->links(array_values($items->all()), $principal);
    }

    /**
     * Remove a link recorded in error, with its Citations; it stays in the audit log. Send its `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version; the body carries the current link', type: 'StaleReferenceLink')]
    public function destroy(Request $request, string $code, string $claim): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $link = $this->links->find($access->incident, $claim);

        try {
            $this->links->withdraw($link, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof ReferenceLink);

            return response()->json(new StaleReferenceLink($stale->getMessage(), $this->views->links([$current], $principal)[0]), 409);
        }

        return response()->noContent();
    }

    protected function claimType(): ClaimType
    {
        return ClaimType::ReferenceLink;
    }

    protected function claim(Incident $incident, string $code): ReferenceLink
    {
        return $this->links->find($incident, $code);
    }
}
