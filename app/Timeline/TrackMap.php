<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Actions\ActionPurpose;
use App\Assertions\AssertionType;
use App\Ocsf\OcsfClass;

final class TrackMap
{
    /** OCSF category key to track; any category not listed is attacker activity. */
    private const array OBSERVATION_CATEGORIES = [
        'remediation' => Track::Remediation,
        'findings' => Track::Investigation,
        'discovery' => Track::Investigation,
    ];

    /** The track stored on the Observation when it was submitted, else the one its OCSF category implies. */
    public static function observation(?OcsfClass $class, ?Track $stored = null): Track
    {
        return $stored ?? self::byCategory($class);
    }

    public static function byCategory(?OcsfClass $class): Track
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
