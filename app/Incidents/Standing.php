<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use Illuminate\Support\Facades\DB;

/**
 * One Principal's Roles and Capabilities across every Incident, read once from their Role Grants and inherited down the tree.
 * Built per request (`Standing::of`); never keep one in a singleton.
 */
final readonly class Standing
{
    /** @param array<string, list<Role>> $rolesByIncident */
    private function __construct(private Principal $principal, private array $rolesByIncident) {}

    public static function of(Principal $principal): self
    {
        /** @var list<object{incident_id: string, role: string}> $rows */
        $rows = DB::select(<<<'SQL'
            with recursive reach(incident_id, role) as (
                select incident_id, role from role_grants where principal_id = ? and deleted_at is null
                union
                select i.id, r.role from incidents i join reach r on i.parent_id = r.incident_id where i.deleted_at is null
            )
            select incident_id, role from reach
            SQL, [$principal->id]);

        $held = [];
        foreach ($rows as $row) {
            $held[$row->incident_id][$row->role] = true;
        }

        $rolesByIncident = [];
        foreach ($held as $incidentId => $roles) {
            $rolesByIncident[$incidentId] = array_values(array_filter(Role::cases(), static fn (Role $role): bool => isset($roles[$role->value])));
        }

        return new self($principal, $rolesByIncident);
    }

    /** @return list<Role> */
    public function roles(Incident $incident): array
    {
        return $this->rolesByIncident[$incident->id] ?? [];
    }

    /** @return list<Capability> */
    public function capabilities(Incident $incident): array
    {
        $held = $this->principal->is_admin ? CapabilityMatrix::forAdministrator() : [];
        foreach ($this->roles($incident) as $role) {
            $held = [...$held, ...CapabilityMatrix::forRole($role)];
        }

        return array_values(array_filter(Capability::cases(), static fn (Capability $capability): bool => in_array($capability, $held, true)));
    }

    public function can(Capability $capability, Incident $incident): bool
    {
        return in_array($capability, $this->capabilities($incident), true);
    }
}
