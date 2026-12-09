<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\RoleGrantData;
use App\Data\RoleGrantPage;
use App\Data\StaleRoleGrant;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Requests\GrantRoleRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\Capability;
use App\Incidents\CapabilityMatrix;
use App\Incidents\Role;
use App\Incidents\RoleGrant;
use App\Models\Principal;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class RoleGrantController extends Controller
{
    /**
     * Who holds which Role on the Incident: grants on it and on its ancestors (`inherited`), oldest first.
     */
    #[Response(200, 'A page of Role Grants', type: 'RoleGrantPage')]
    #[Response(403, 'Needs incident.view on the Incident')]
    #[RequiresCapability(Capability::IncidentView)]
    public function index(Request $request, string $incident): RoleGrantPage
    {
        $on = $this->incident($request);
        $page = CursorPage::of(
            RoleGrant::query()->inForceOn($on)->orderBy('id'),
            $request,
            static fn (RoleGrant $grant): RoleGrantData => RoleGrantData::fromGrant($grant, $on),
        );

        return new RoleGrantPage($page['data'], $page['next_cursor']);
    }

    /**
     * Give a person a Role on the Incident and its sub-incidents (`role.grant`: Investigators, Administrators). Reviewer
     * is Administrator-only, and an Administrator may grant it to themselves; every grant is audited.
     */
    #[Response(201, 'The Role Grant', type: 'RoleGrantData')]
    #[Response(403, 'Needs role.grant on the Incident, or an Administrator for Reviewer')]
    #[RequiresCapability(Capability::RoleGrant)]
    public function store(GrantRoleRequest $request, string $incident): JsonResponse
    {
        $role = $request->role();
        $this->requireAdministratorForReviewer($this->principal($request), $role);
        $on = $this->incident($request);

        try {
            $grant = RoleGrant::query()->create([
                'incident_id' => $on->id,
                'principal_id' => $request->principal()->id,
                'role' => $role,
                'author_id' => $this->principal($request)->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['role' => 'They already hold that Role on this Incident.']);
        }

        return response()->json(RoleGrantData::fromGrant($grant->load(['incident', 'principal', 'author']), $on), 201);
    }

    /**
     * Remove a Role Grant held directly on this Incident (revoke an inherited one on its own Incident). Send `?version=`.
     * The grant stays in the audit log.
     */
    #[Response(204, 'Revoked')]
    #[Response(403, 'Needs role.grant on the Incident, or an Administrator for Reviewer')]
    #[Response(409, 'Stale version; the body carries the current grant', type: StaleRoleGrant::class)]
    #[RequiresCapability(Capability::RoleGrant)]
    public function destroy(VersionRequest $request, string $incident, string $grant): HttpResponse
    {
        $held = RoleGrant::query()->where('incident_id', $this->incident($request)->id)->whereKey($grant)->firstOr(static fn () => abort(404));
        $this->requireAdministratorForReviewer($this->principal($request), $held->role);
        $held->tombstone($request->integer('version'), $this->principal($request));

        return response()->noContent();
    }

    private function requireAdministratorForReviewer(Principal $caller, Role $role): void
    {
        if (CapabilityMatrix::grantedByAdministratorOnly($role) && ! $caller->is_admin) {
            throw new AccessDeniedHttpException("Only an Administrator grants or revokes the {$role->value} Role");
        }
    }
}
