<?php

declare(strict_types=1);

namespace App\Indicators;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** ATT&CK enterprise tactic names as STIX `kill_chain_phases` phase names (chain `mitre-attack`). */
#[TypeScript]
enum Tactic: string
{
    case Reconnaissance = 'reconnaissance';
    case ResourceDevelopment = 'resource-development';
    case InitialAccess = 'initial-access';
    case Execution = 'execution';
    case Persistence = 'persistence';
    case PrivilegeEscalation = 'privilege-escalation';
    case DefenseEvasion = 'defense-evasion';
    case CredentialAccess = 'credential-access';
    case Discovery = 'discovery';
    case LateralMovement = 'lateral-movement';
    case Collection = 'collection';
    case CommandAndControl = 'command-and-control';
    case Exfiltration = 'exfiltration';
    case Impact = 'impact';
}
