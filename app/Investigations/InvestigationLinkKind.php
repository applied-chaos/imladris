<?php

declare(strict_types=1);

namespace App\Investigations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What an Investigation may point at. `CoverageStateAssertion` names an `entity_state` Assertion of the coverage dimension (what the
 * Investigation has looked at, ADR 0045) and, like `Assertion`, uses `investigation_links.assertion_id`; the Briefing lists it in
 * `coverage`, apart from `assertions`.
 */
#[TypeScript]
enum InvestigationLinkKind: string
{
    case AgentRun = 'agent_run';
    case Assertion = 'assertion';
    case CoverageStateAssertion = 'coverage_state_assertion';
}
