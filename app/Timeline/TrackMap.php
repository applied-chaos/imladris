<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Actions\ActionPurpose;
use App\Assertions\AssertionType;
use App\Ocsf\OcsfClass;

/**
 * Which track each kind of item sits on, as data. An Observation records what a source saw, so it sits on the attacker track
 * unless its OCSF category says a defender produced it (a finding or a query: investigation; a remediation event: remediation);
 * unmapped `other` Observations are activity too. An Assertion sits where its type says (exfiltration has its own track, a
 * State Assertion and a free-form `other` claim are the analyst's, so investigation). An Action sits on the track of its purpose, `other` on the defender's.
 */
final class TrackMap
{
    /** OCSF category key to track; any category not listed is attacker activity. */
    private const array OBSERVATION_CATEGORIES = [
        'remediation' => Track::Remediation,
        'findings' => Track::Investigation,
        'discovery' => Track::Investigation,
    ];

    public static function observation(?OcsfClass $class): Track
    {
        return $class === null ? Track::Attacker : (self::OBSERVATION_CATEGORIES[$class->category] ?? Track::Attacker);
    }

    public static function assertion(AssertionType $type): Track
    {
        return match ($type) {
            AssertionType::Exfiltration => Track::Exfiltration,
            AssertionType::InitialAccess, AssertionType::Execution, AssertionType::Persistence, AssertionType::PrivilegeEscalation,
            AssertionType::CredentialAccess, AssertionType::LateralMovement, AssertionType::Discovery, AssertionType::Collection,
            AssertionType::CommandAndControl, AssertionType::Impact, AssertionType::Attribution => Track::Attacker,
            AssertionType::EntityState, AssertionType::VulnerabilityState, AssertionType::Other => Track::Investigation,
        };
    }

    public static function action(ActionPurpose $purpose): Track
    {
        return match ($purpose) {
            ActionPurpose::Containment, ActionPurpose::Other => Track::Defender,
            ActionPurpose::Remediation => Track::Remediation,
            ActionPurpose::Investigation => Track::Investigation,
        };
    }
}
