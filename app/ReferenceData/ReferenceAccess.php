<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Admins and Leads of any Incident change Reference Data directly; Analysts of any Incident propose changes (ADR 0011). */
final readonly class ReferenceAccess
{
    public function __construct(public bool $canEdit, public bool $canPropose) {}

    public static function of(Principal $principal): self
    {
        if ($principal->is_admin) {
            return new self(true, false);
        }
        if ($principal->kind !== PrincipalKind::Human) {
            return new self(false, false);
        }
        $roles = IncidentMember::query()->where('principal_id', $principal->id)->pluck('role');
        $canEdit = $roles->contains(Role::Lead);

        return new self($canEdit, ! $canEdit && $roles->contains(Role::Analyst));
    }

    public static function requireEditor(Principal $principal): void
    {
        if (! self::of($principal)->canEdit) {
            throw new AccessDeniedHttpException('Only a Lead or an Admin can change Reference Data directly');
        }
    }
}
