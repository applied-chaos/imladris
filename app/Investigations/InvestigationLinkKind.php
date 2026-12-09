<?php

declare(strict_types=1);

namespace App\Investigations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What an Investigation may point at. #138 adds `CoverageStateAssertion` here: it names an Assertion (so it reuses
 * `investigation_links.assertion_id`; widen the table's check constraint, add no table) and the Briefing lists it beside `assertions`.
 */
#[TypeScript]
enum InvestigationLinkKind: string
{
    case AgentRun = 'agent_run';
    case Assertion = 'assertion';
}
