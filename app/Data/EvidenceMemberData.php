<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A person who can be named on Restricted Evidence or chosen as its collector. */
#[TypeScript]
final class EvidenceMemberData extends Data
{
    public function __construct(public string $username, public Role $role) {}

    /**
     * Human members by username; Agents are never named.
     *
     * @return list<self>
     */
    public static function forIncident(Incident $incident): array
    {
        $rows = IncidentMember::query()->where('incident_id', $incident->id)->with('principal')->get()
            ->filter(static fn (IncidentMember $m): bool => $m->principal->kind === PrincipalKind::Human)
            ->map(static fn (IncidentMember $m): self => new self($m->principal->username, $m->role))
            ->sortBy('username')->values()->all();

        return array_values($rows);
    }
}
