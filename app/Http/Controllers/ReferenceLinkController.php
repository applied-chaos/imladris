<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Data\ReferenceLinkData;
use App\Data\StaleReferenceLink;
use App\Findings\Finding;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Http\Requests\ReferenceLinkListRequest;
use App\Http\Requests\StoreReferenceLinkRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\ReferenceData\ReferenceItems;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinkPresenter;
use App\ReferenceData\ReferenceLinks;
use App\Timeline\Event;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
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
     * Record that a Threat Actor is `attributed-to` an Intrusion Set or `uses` an Attack Pattern. A Threat Actor, Event or Finding `targets` a Vulnerability. A claim with its own Confidence, Citations and Review State; an Agent's starts `proposed`.
     */
    #[Response(201, 'The recorded link', type: 'ReferenceLinkData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreReferenceLinkRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);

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
     * An Incident's links to Reference Data in code order, optionally for one source record (Observation, Event or Finding) or one Reference Data item (REF- code or ATT&CK id).
     *
     * @return list<ReferenceLinkData>
     */
    #[Response(200, 'Links', type: 'list<ReferenceLinkData>')]
    #[RequiresRole(Role::Viewer)]
    public function index(ReferenceLinkListRequest $request, string $code): array
    {
        $principal = $this->principal($request);
        $access = $this->access($request);

        try {
            $wanted = $request->string('source')->toString();
            $source = ! $request->has('source') ? null : match (true) {
                str_starts_with($wanted, 'EVT-') => Event::query()->where('incident_id', $access->incident->id)->where('code', $wanted)->first() ?? throw new NotFoundHttpException("{$wanted} is not an Event in this Incident."),
                str_starts_with($wanted, 'FD-') => Finding::query()->where('incident_id', $access->incident->id)->where('code', $wanted)->first() ?? throw new NotFoundHttpException("{$wanted} is not a Finding in this Incident."),
                default => $this->observations->find($access->incident, $wanted, tombstones: true),
            };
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
    #[Response(409, 'Stale version; the body carries the current link', type: StaleReferenceLink::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $claim): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $link = $this->links->find($access->incident, $claim);

        $this->links->withdraw($link, $request->integer('version'), $principal);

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
