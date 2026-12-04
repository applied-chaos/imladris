<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Data\RelationshipData;
use App\Data\RelationshipTypeData;
use App\Data\StaleRelationship;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Http\Requests\StoreRelationshipRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;
use App\Observations\Relationship;
use App\Observations\Relationships;
use App\Observations\RelationshipType;
use App\Records\StaleRecord;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RelationshipController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly Relationships $relationships,
        private readonly Observations $observations,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    /**
     * The fixed vocabulary of Relationship types (STIX names plus ours) and the kinds each joins.
     *
     * @return list<RelationshipTypeData>
     */
    #[Response(200, 'Relationship types', type: 'list<RelationshipTypeData>')]
    public function types(Request $request, string $code): array
    {
        IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return array_map(static fn (RelationshipType $t): RelationshipTypeData => new RelationshipTypeData(
            $t->value,
            $t->description(),
            $t->pairs() === null ? null : array_map(static fn (array $pair): array => [$pair[0], $pair[1]], $t->pairs()),
        ), RelationshipType::cases());
    }

    /**
     * An Incident's Relationships in code order, optionally only those touching one Observation.
     *
     * @return list<RelationshipData>
     */
    #[Response(200, 'Relationships', type: 'list<RelationshipData>')]
    public function index(Request $request, string $code): array
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate(['observation' => ['sometimes', 'string', 'regex:/^[A-Z]{2}-\d+$/']]);
        $touching = $request->has('observation') ? $this->observations->find($access->incident, $request->string('observation')->toString(), tombstones: true) : null;

        $items = Relationship::query()->where('incident_id', $access->incident->id)
            ->when($touching !== null, static fn ($q) => $q->where(static fn ($w) => $w->where('source_id', $touching?->id)->orWhere('target_id', $touching?->id)))
            ->orderBy('code')->get();

        return $this->presenter->relationships(array_values($items->all()), $principal);
    }

    /**
     * Link two Observations with a typed, directed Relationship, optionally within a time window and citing Evidence. Agents' Relationships start `proposed`. `duplicate-of` is recorded by Merge only.
     */
    #[Response(201, 'The recorded Relationship', type: 'RelationshipData')]
    public function store(StoreRelationshipRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $type = $request->enum('type', RelationshipType::class);
        assert($type instanceof RelationshipType);

        $relationship = $this->relationships->record(
            $access->incident,
            $type,
            $request->string('source')->toString(),
            $request->string('target')->toString(),
            $request->filled('start_time') ? $request->string('start_time')->toString() : null,
            $request->filled('stop_time') ? $request->string('stop_time')->toString() : null,
            $request->filled('confidence') ? $request->integer('confidence') : null,
            $request->string('description')->toString(),
            $request->citations(),
            $principal,
        );

        return response()->json($this->presenter->relationships([$relationship], $principal)[0], 201);
    }

    /**
     * One Relationship with its Citations.
     */
    #[Response(200, 'The Relationship', type: 'RelationshipData')]
    public function show(Request $request, string $code, string $claim): RelationshipData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->presenter->relationships([$this->relationships->find($access->incident, $claim)], $principal)[0];
    }

    /**
     * Remove a Relationship recorded in error, with its Citations; it stays in the audit log. Send its `version`.
     */
    #[Response(204, 'Withdrawn')]
    #[Response(409, 'Stale version, or a duplicate-of recorded by a Merge; a stale body carries the current Relationship', type: 'StaleRelationship')]
    public function destroy(Request $request, string $code, string $claim): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $relationship = $this->relationships->find($access->incident, $claim);

        try {
            $this->relationships->withdraw($relationship, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Relationship);

            return response()->json(new StaleRelationship($stale->getMessage(), $this->presenter->relationships([$current], $principal)[0]), 409);
        }

        return response()->noContent();
    }

    protected function claimType(): ClaimType
    {
        return ClaimType::Relationship;
    }

    protected function claim(Incident $incident, string $code): Relationship
    {
        return $this->relationships->find($incident, $code);
    }
}
