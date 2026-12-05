<?php

declare(strict_types=1);

namespace App\Actions;

use App\Observations\Kind;
use App\ReferenceData\RefKind;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How a Course of Action relates to a target (ADR 0032): `mitigates` reduces risk, `remediates` removes or restores.
 * ponytail: Malware and Tool targets wait for their ADR 0031 Reference kinds.
 */
#[TypeScript]
enum ActionRelation: string
{
    case Mitigates = 'mitigates';
    case Remediates = 'remediates';

    /** @return list<Kind> Observation kinds the Incident can target */
    public function observationKinds(): array
    {
        return match ($this) {
            self::Mitigates => [Kind::Exposure],
            self::Remediates => [Kind::Exposure, Kind::Host, Kind::UserAccount],
        };
    }

    /** @return list<RefKind> */
    public function referenceKinds(): array
    {
        return match ($this) {
            self::Mitigates => [RefKind::Vulnerability, RefKind::AttackPattern],
            self::Remediates => [RefKind::Vulnerability],
        };
    }
}
