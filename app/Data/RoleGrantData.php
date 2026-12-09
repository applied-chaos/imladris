<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Incidents\RoleGrant;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Role Grant in force on an Incident. `inherited` grants sit on an ancestor (named by `incident_reference`) and are revoked there. */
#[TypeScript]
final class RoleGrantData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public int $version,
        public string $incident_id,
        public string $incident_reference,
        public string $principal_id,
        public string $username,
        public string $display_name,
        public Role $role,
        public bool $inherited,
        public ?string $granted_by,
        public string $granted_at,
    ) {}

    /** @param Incident|null $on the Incident being viewed; null means the grant's own */
    public static function fromGrant(RoleGrant $grant, ?Incident $on = null): self
    {
        return new self(
            $grant->id,
            $grant->reference,
            $grant->version,
            $grant->incident_id,
            $grant->incident->reference,
            $grant->principal_id,
            $grant->principal->username,
            $grant->principal->effectiveName(),
            $grant->role,
            $on !== null && $grant->incident_id !== $on->id,
            $grant->author?->username,
            $grant->created_at->toIso8601String(),
        );
    }
}
