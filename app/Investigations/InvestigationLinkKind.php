<?php

declare(strict_types=1);

namespace App\Investigations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an Investigation may point at. `CoverageStateAssertion` is listed in the Briefing's `coverage`, apart from `assertions`. */
#[TypeScript]
enum InvestigationLinkKind: string
{
    case AgentRun = 'agent_run';
    case Assertion = 'assertion';
    case CoverageStateAssertion = 'coverage_state_assertion';
}
