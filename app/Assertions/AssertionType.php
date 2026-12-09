<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The closed list of Assertion types (ADR 0041, PRD FR-06), plus `other` for a claim no type fits. Each type owns a versioned JSON
 * Schema for its `details` at `resources/schemas/assertions/<value>/<version>.json` (see `AssertionSchemas`). Add a type: a case
 * here, an arm in `subject()` and `object()`, and a `1.json`; a new schema version is a new file, never an edit of an old one.
 */
#[TypeScript]
enum AssertionType: string
{
    case InitialAccess = 'initial_access';
    case Execution = 'execution';
    case Persistence = 'persistence';
    case PrivilegeEscalation = 'privilege_escalation';
    case CredentialAccess = 'credential_access';
    case LateralMovement = 'lateral_movement';
    case Discovery = 'discovery';
    case Collection = 'collection';
    case Exfiltration = 'exfiltration';
    case CommandAndControl = 'command_and_control';
    case Impact = 'impact';
    case Attribution = 'attribution';
    case EntityState = 'entity_state';
    case VulnerabilityState = 'vulnerability_state';
    case Other = 'other';

    /** What the subject slot holds: an Entity for every type except those about a Vulnerability Instance. The object slot is always an Entity. */
    public function subjectKind(): SubjectKind
    {
        return match ($this) {
            self::VulnerabilityState => SubjectKind::VulnerabilityInstance,
            default => SubjectKind::Entity,
        };
    }

    /** The Entity the claim is about: the host that was accessed, the account that moved, the actor. */
    public function subject(): Presence
    {
        return match ($this) {
            self::Other => Presence::Optional,
            default => Presence::Required,
        };
    }

    /** A second Entity the claim relates the subject to: where movement went, where data was sent, who is blamed. */
    public function object(): Presence
    {
        return match ($this) {
            self::LateralMovement => Presence::Required,
            self::InitialAccess, self::Discovery, self::Exfiltration, self::CommandAndControl, self::Attribution, self::Other => Presence::Optional,
            self::Execution, self::Persistence, self::PrivilegeEscalation, self::CredentialAccess, self::Collection, self::Impact, self::EntityState, self::VulnerabilityState => Presence::Forbidden,
        };
    }
}
