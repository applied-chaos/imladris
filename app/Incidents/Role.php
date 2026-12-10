<?php

declare(strict_types=1);

namespace App\Incidents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a Principal may do on one Incident and its sub-incidents; `CapabilityMatrix` says what each Role may do. */
#[TypeScript]
enum Role: string
{
    case Investigator = 'investigator';
    case Reviewer = 'reviewer';
    case BlueTeamOperator = 'blue_team_operator';
    case Agent = 'agent';
    case ReadOnlyStakeholder = 'read_only_stakeholder';
}
