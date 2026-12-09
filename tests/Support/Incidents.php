<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Incidents\RoleGrant;
use App\Models\Principal;

/** Builds Incident trees and Role Grants for tests of any incident-bound route. */
final class Incidents
{
    /** A top-level Incident, or a sub-incident of `$parent`. */
    public static function create(string $title = 'Incident', ?Incident $parent = null, ?Principal $author = null): Incident
    {
        return Incident::query()->create([
            'parent_id' => $parent?->id,
            'title' => $title,
            'author_id' => ($author ?? Principal::factory()->admin()->create())->id,
        ]);
    }

    public static function grant(Principal $principal, Incident $incident, Role $role, ?Principal $by = null): RoleGrant
    {
        return RoleGrant::query()->create([
            'incident_id' => $incident->id,
            'principal_id' => $principal->id,
            'role' => $role,
            'author_id' => ($by ?? Principal::factory()->admin()->create())->id,
        ]);
    }

    /** A new person holding `$role` on `$incident`: `Api::as(Incidents::holding(Role::Agent, $incident))`. */
    public static function holding(Role $role, Incident $incident): Principal
    {
        $principal = Principal::factory()->create();
        self::grant($principal, $incident, $role);

        return $principal;
    }
}
