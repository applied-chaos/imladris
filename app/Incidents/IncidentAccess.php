<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Models\PrincipalKind;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** What one Principal may do in one Incident. Admins and Agents get nothing here without membership. */
final readonly class IncidentAccess
{
    public function __construct(public Incident $incident, public Role $role) {}

    /**
     * Non-members get 404 so an Incident's existence stays hidden; members below `$minimum` get 403.
     */
    public static function require(Principal $principal, string $code, Role $minimum): self
    {
        $incident = Incident::query()->where('code', $code)->first();
        $role = $incident === null ? null : self::roleOf($principal, $incident);
        if ($incident === null || $role === null) {
            throw new NotFoundHttpException('Incident not found');
        }
        if (! $role->atLeast($minimum)) {
            throw new AccessDeniedHttpException("Requires the {$minimum->value} role");
        }

        return new self($incident, $role);
    }

    public static function roleOf(Principal $principal, Incident $incident): ?Role
    {
        if ($principal->kind !== PrincipalKind::Human) {
            return null;
        }

        return IncidentMember::query()
            ->where('incident_id', $incident->id)
            ->where('principal_id', $principal->id)
            ->first()?->role;
    }
}
