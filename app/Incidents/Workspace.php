<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Data\IncidentData;
use App\Data\IncidentWorkspaceData;
use App\Data\RoleGrantData;
use App\Models\Principal;

/** Assembles the Incident workspace page's props from the same queries the API serves. */
final class Workspace
{
    public static function for(Principal $principal, ?Incident $selected): IncidentWorkspaceData
    {
        $standing = Standing::of($principal);

        return new IncidentWorkspaceData(
            array_values(Incident::query()->visibleTo($principal)->with('parent')->orderBy('reference_number')->get()
                ->map(static fn (Incident $incident): IncidentData => IncidentData::fromIncident($incident, $standing))->all()),
            $selected === null ? null : IncidentData::fromIncident($selected->loadMissing('parent'), $standing),
            $selected === null ? [] : array_values(RoleGrant::query()->inForceOn($selected)->orderBy('id')->get()
                ->map(static fn (RoleGrant $grant): RoleGrantData => RoleGrantData::fromGrant($grant, $selected))->all()),
            $principal->is_admin,
        );
    }
}
