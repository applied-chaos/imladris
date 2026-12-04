<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Agents\AgentToken;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** What one Principal may do in one Incident. Admins get nothing without membership; Agents only what their token is bound to. */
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

    /** Agents cannot manage membership or tokens; every route that needs a person calls this. */
    public static function requireHuman(Principal $principal, string $code, Role $minimum): self
    {
        $access = self::require($principal, $code, $minimum);
        if ($principal->kind === PrincipalKind::Agent) {
            throw new AccessDeniedHttpException('Agents cannot do this');
        }

        return $access;
    }

    /** Accepting or rejecting a claim: Analysts and Leads who are people (ADR 0003). */
    public static function requireReviewer(Principal $principal, string $code): self
    {
        $access = self::require($principal, $code, Role::Analyst);
        if ($principal->kind === PrincipalKind::Agent) {
            throw new AccessDeniedHttpException('Agents cannot review');
        }

        return $access;
    }

    public static function roleOf(Principal $principal, Incident $incident): ?Role
    {
        if ($principal->kind === PrincipalKind::Agent) {
            return self::agentRole($principal, $incident);
        }

        return IncidentMember::query()
            ->where('incident_id', $incident->id)
            ->where('principal_id', $principal->id)
            ->first()?->role;
    }

    /** An Agent acts as an Analyst in the one Incident its current, unexpired token is bound to. */
    private static function agentRole(Principal $agent, Incident $incident): ?Role
    {
        $tokenId = $agent->currentTokenId();
        $token = $tokenId === null ? null : AgentToken::query()->where('passport_token_id', $tokenId)->first();

        return $token !== null && $token->incident_id === $incident->id && $token->isActive() ? Role::Analyst : null;
    }
}
