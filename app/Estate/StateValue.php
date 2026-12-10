<?php

declare(strict_types=1);

namespace App\Estate;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a State Assertion says about one dimension (ADR 0045). `Unknown` is only derived when none is accepted, never written; `investigated_no_evidence` never stands in for `not_compromised`. */
#[TypeScript]
enum StateValue: string
{
    case Unknown = 'unknown';

    case Suspected = 'suspected';
    case Confirmed = 'confirmed';
    case InvestigatedNoEvidence = 'investigated_no_evidence';
    case NotCompromised = 'not_compromised';

    case NotContained = 'not_contained';
    case PartiallyContained = 'partially_contained';
    case Contained = 'contained';

    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Remediated = 'remediated';

    case NotInvestigated = 'not_investigated';
    case InvestigatedWithFindings = 'investigated_with_findings';

    case Exposed = 'exposed';
    case NotExposed = 'not_exposed';
    case Verified = 'verified';
}
