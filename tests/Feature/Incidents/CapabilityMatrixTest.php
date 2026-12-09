<?php

declare(strict_types=1);

use App\Incidents\Capability;
use App\Incidents\CapabilityMatrix;
use App\Incidents\Role;

it('lets no Role the Agent may hold review an Assertion', function (Role $role): void {
    expect(CapabilityMatrix::agentMayHold($role) && in_array(Capability::AssertionReview, CapabilityMatrix::forRole($role), true))->toBeFalse();
})->with(Role::cases());

it('keeps Reviewer out of Agent hands and Administrator-only to grant', function (): void {
    expect(CapabilityMatrix::agentMayHold(Role::Reviewer))->toBeFalse()
        ->and(CapabilityMatrix::grantedByAdministratorOnly(Role::Reviewer))->toBeTrue()
        ->and(CapabilityMatrix::grantedByAdministratorOnly(Role::Agent))->toBeFalse();
});

it('holds every Capability under at least one Role', function (): void {
    $held = array_merge(...array_map(CapabilityMatrix::forRole(...), Role::cases()));
    $unheld = array_filter(Capability::cases(), static fn (Capability $capability): bool => ! in_array($capability, $held, true));

    expect($unheld)->toBe([]);
});

it('lets only Reviewers review and gives Administrators no investigation Capability', function (): void {
    $reviewing = array_filter(Role::cases(), static fn (Role $role): bool => in_array(Capability::AssertionReview, CapabilityMatrix::forRole($role), true));

    expect(array_values($reviewing))->toBe([Role::Reviewer])
        ->and(CapabilityMatrix::forAdministrator())->toBe([Capability::IncidentView, Capability::RoleGrant]);
});
