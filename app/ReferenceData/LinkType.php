<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Observations\Kind;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How an Incident's record points at Reference Data. */
#[TypeScript]
enum LinkType: string
{
    case AttributedTo = 'attributed-to';
    case Targets = 'targets';
    case Uses = 'uses';
    case SampleOf = 'sample-of';

    /** @return list<RefKind> the Reference Data kinds this type points at */
    public function targets(): array
    {
        return match ($this) {
            self::AttributedTo => [RefKind::IntrusionSet],
            self::Targets => [RefKind::Vulnerability],
            self::Uses => [RefKind::AttackPattern, RefKind::Malware, RefKind::Tool],
            self::SampleOf => [RefKind::Malware, RefKind::Tool],
        };
    }

    /** @return list<LinkSource> */
    public function sources(): array
    {
        return match ($this) {
            self::AttributedTo, self::SampleOf => [LinkSource::Observation],
            self::Targets, self::Uses => [LinkSource::Observation, LinkSource::Event, LinkSource::Finding],
        };
    }

    /** @return list<Kind> the Observation kinds that may be the source */
    public function observationKinds(): array
    {
        return match ($this) {
            self::AttributedTo, self::Targets, self::Uses => [Kind::ThreatActor],
            self::SampleOf => [Kind::File],
        };
    }
}
