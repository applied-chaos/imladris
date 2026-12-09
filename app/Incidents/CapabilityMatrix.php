<?php

declare(strict_types=1);

namespace App\Incidents;

/**
 * The fixed Role to Capability matrix (ADR 0043), the only place that says what a Role may do.
 *
 * Add a Capability: add the enum case, then name it in each Role's list below. Add a Role: add the enum case; every
 * `match` here and in the TypeScript labels then fails to compile until it has an arm.
 */
final class CapabilityMatrix
{
    /** @return list<Capability> */
    public static function forRole(Role $role): array
    {
        $read = [
            Capability::IncidentView, Capability::EvidenceRead, Capability::EvidenceReadDerived, Capability::ObservationRead, Capability::AssertionRead,
            Capability::EntityRead, Capability::ActionRead, Capability::VulnerabilityRead, Capability::TimelineRead, Capability::ReportRead,
            Capability::InvestigationRead,
        ];

        return match ($role) {
            Role::Investigator => [
                ...$read,
                Capability::IncidentCreate, Capability::RoleGrant, Capability::EvidenceRegister, Capability::EvidenceReadRestricted,
                Capability::ObservationSubmit, Capability::ObservationRetract, Capability::ClockSkewManage,
                Capability::AssertionPropose, Capability::EntityRegister, Capability::EntityManage, Capability::VulnerabilityRecord, Capability::VulnerabilityManage,
                Capability::ActionRecord, Capability::InvestigationManage,
            ],
            Role::Reviewer => [...$read, Capability::EvidenceReadRestricted, Capability::AssertionReview, Capability::ReportPublish],
            Role::BlueTeamOperator => [...$read, Capability::ActionRecord],
            Role::Agent => [...$read, Capability::EvidenceRegister, Capability::ObservationSubmit, Capability::AssertionPropose, Capability::EntityRegister, Capability::VulnerabilityRecord, Capability::RunRecord, Capability::InvestigationManage],
            Role::ReadOnlyStakeholder => [
                Capability::IncidentView, Capability::EvidenceReadDerived, Capability::AssertionRead, Capability::TimelineRead, Capability::ReportRead,
            ],
        };
    }

    /**
     * What an Administrator holds on every Incident without a Role Grant: administering access, nothing in the investigation.
     *
     * @return list<Capability>
     */
    public static function forAdministrator(): array
    {
        return [Capability::IncidentView, Capability::RoleGrant];
    }

    /** Whether granting the Role is reserved to Administrators (Investigators grant every other Role). */
    public static function grantedByAdministratorOnly(Role $role): bool
    {
        return match ($role) {
            Role::Reviewer => true,
            Role::Investigator, Role::BlueTeamOperator, Role::Agent, Role::ReadOnlyStakeholder => false,
        };
    }

    /** Whether an Agent Principal may hold the Role: never Reviewer, so an Agent's work always waits for a person. */
    public static function agentMayHold(Role $role): bool
    {
        return match ($role) {
            Role::Reviewer => false,
            Role::Investigator, Role::BlueTeamOperator, Role::Agent, Role::ReadOnlyStakeholder => true,
        };
    }
}
