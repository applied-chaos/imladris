<?php

declare(strict_types=1);

namespace App\Web;

use App\Incidents\IncidentAccess;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;

/** What one caller may do on an Incident page; the one place the closed-Incident rule meets the role rules. */
final readonly class Capabilities
{
    private function __construct(public Role $role, public bool $person, public bool $closed) {}

    public static function of(IncidentAccess $access, Principal $principal): self
    {
        return new self($access->role, $principal->kind === PrincipalKind::Human, $access->incident->status === IncidentStatus::Closed);
    }

    /** Analyst or above on an open Incident (Agents too). */
    public function write(): bool
    {
        return ! $this->closed && $this->role->atLeast(Role::Analyst);
    }

    /** As `write()`, for routes that are people only. */
    public function writeAsPerson(): bool
    {
        return $this->person && $this->write();
    }

    /** A Lead who is a person on an open Incident. */
    public function manage(): bool
    {
        return $this->person && ! $this->closed && $this->role === Role::Lead;
    }

    /** Role rules only, for routes that stay open on a closed Incident (exports, Reports, Status). */
    public function analyst(): bool
    {
        return $this->role->atLeast(Role::Analyst);
    }

    public function analystPerson(): bool
    {
        return $this->person && $this->analyst();
    }

    public function leadPerson(): bool
    {
        return $this->person && $this->role === Role::Lead;
    }
}
