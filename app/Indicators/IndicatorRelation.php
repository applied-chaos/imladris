<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Observations\Kind;
use App\ReferenceData\RefKind;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How an Indicator relates to a record (ADR 0033): `based-on` what it was built from, `indicates` what it detects. */
#[TypeScript]
enum IndicatorRelation: string
{
    case BasedOn = 'based-on';
    case Indicates = 'indicates';

    /** @return list<Kind>|null null when any Observation of the Incident will do */
    public function observationKinds(): ?array
    {
        return match ($this) {
            self::BasedOn => null,
            self::Indicates => [Kind::ThreatActor],
        };
    }

    /** @return list<RefKind> */
    public function referenceKinds(): array
    {
        return match ($this) {
            self::BasedOn => [],
            self::Indicates => [RefKind::AttackPattern, RefKind::IntrusionSet, RefKind::Malware, RefKind::Tool],
        };
    }
}
