<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\IncidentData;
use App\Data\StaleIncident;
use App\Http\Requests\StoreIncidentRequest;
use App\Http\Requests\UpdateIncidentRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentMember;
use App\Incidents\IncidentPresenter;
use App\Incidents\OpenIncident;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use App\Records\Pap;
use App\Records\StaleRecord;
use App\Records\Tlp;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class IncidentController extends Controller
{
    public function __construct(private readonly IncidentPresenter $presenter) {}

    /**
     * Incidents the caller is a member of, most recent activity first.
     *
     * @return list<IncidentData>
     */
    #[Response(200, 'The caller\'s Incidents', type: 'list<IncidentData>')]
    public function index(Request $request): array
    {
        $principal = $this->principal($request);
        $memberships = IncidentMember::query()->where('principal_id', $principal->id)
            ->with('incident')->get();
        $pairs = [];
        foreach ($memberships as $membership) {
            $pairs[] = [$membership->incident, $membership->role];
        }
        $views = $this->presenter->present($pairs);
        usort($views, static fn (IncidentData $a, IncidentData $b): int => $b->last_activity_at <=> $a->last_activity_at);

        return $views;
    }

    /**
     * Open an Incident. The caller becomes its Lead.
     */
    #[Response(201, 'The new Incident', type: 'IncidentData')]
    public function store(StoreIncidentRequest $request, OpenIncident $open): JsonResponse
    {
        $principal = $this->principal($request);
        if ($principal->kind !== PrincipalKind::Human) {
            throw new AccessDeniedHttpException('Only humans open Incidents');
        }

        $members = [];
        foreach (array_keys($request->array('members')) as $i) {
            $role = $request->enum("members.{$i}.role", Role::class);
            assert($role instanceof Role);
            $members[] = ['username' => $request->string("members.{$i}.username")->toString(), 'role' => $role];
        }

        $incident = $open(
            $principal,
            $request->string('title')->toString(),
            $request->string('summary')->toString(),
            $request->enum('default_tlp', Tlp::class),
            $request->enum('default_pap', Pap::class),
            $members,
        );

        return response()->json($this->presenter->one($incident, Role::Lead), 201);
    }

    #[Response(200, 'The Incident', type: 'IncidentData')]
    public function show(Request $request, string $code): IncidentData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return $this->presenter->one($access->incident, $access->role);
    }

    /**
     * Change an Incident's title, summary or default markings (Lead only). Send the `version` you read.
     */
    #[Response(200, 'The updated Incident', type: 'IncidentData')]
    #[Response(409, 'Stale version; the body carries the current Incident', type: 'StaleIncident')]
    public function update(UpdateIncidentRequest $request, string $code): IncidentData|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Lead);
        $changes = array_filter([
            'title' => $request->input('title'),
            'summary' => $request->input('summary'),
            'default_tlp' => $request->enum('default_tlp', Tlp::class),
            'default_pap' => $request->enum('default_pap', Pap::class),
        ], static fn (mixed $value): bool => $value !== null);

        try {
            $incident = $access->incident->change($request->integer('version'), $changes, $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof Incident);

            return response()->json(new StaleIncident($stale->getMessage(), $this->presenter->one($current, $access->role)), 409);
        }

        return $this->presenter->one($incident, $access->role);
    }
}
