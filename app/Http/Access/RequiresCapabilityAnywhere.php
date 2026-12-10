<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Models\Principal;
use Attribute;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * For estate-wide records such as Entities, which belong to no one Incident: the caller must hold the Capability through a
 * Role Grant on at least one Incident. Use `RequiresCapability` for anything that hangs off an Incident.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresCapabilityAnywhere implements AccessRequirement
{
    public function __construct(public Capability $capability) {}

    public function check(Request $request, Principal $principal): void
    {
        if (! Standing::of($principal)->canAnywhere($this->capability)) {
            throw new AccessDeniedHttpException("Requires {$this->capability->value} on at least one Incident");
        }
    }
}
