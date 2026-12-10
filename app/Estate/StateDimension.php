<?php

declare(strict_types=1);

namespace App\Estate;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The independent things the estate tracks about an Entity (ADR 0045, PRD FR-12). Declaration order is display order. Each owns the
 * values a State Assertion may give it; `resources/schemas/assertions/entity_state/1.json` repeats them and a test keeps the two equal.
 */
#[TypeScript]
enum StateDimension: string
{
    case Compromise = 'compromise';
    case Containment = 'containment';
    case Remediation = 'remediation';
    case Coverage = 'coverage';

    /** @return list<StateValue> what may be written for this dimension, never `Unknown` */
    public function values(): array
    {
        return match ($this) {
            self::Compromise => [StateValue::Suspected, StateValue::Confirmed, StateValue::InvestigatedNoEvidence, StateValue::NotCompromised],
            self::Containment => [StateValue::NotContained, StateValue::PartiallyContained, StateValue::Contained],
            self::Remediation => [StateValue::NotStarted, StateValue::InProgress, StateValue::Remediated],
            self::Coverage => [StateValue::NotInvestigated, StateValue::InProgress, StateValue::InvestigatedNoEvidence, StateValue::InvestigatedWithFindings],
        };
    }

    /** Whether `$value` can be read for this dimension: a writable value, or `Unknown` when nothing is accepted. */
    public function reads(StateValue $value): bool
    {
        return $value === StateValue::Unknown || in_array($value, $this->values(), true);
    }
}
