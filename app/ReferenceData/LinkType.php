<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How an Incident's record points at Reference Data. */
#[TypeScript]
enum LinkType: string
{
    case AttributedTo = 'attributed-to';
    case Targets = 'targets';
    case Uses = 'uses';

    /** The Reference Data kind this type points at. */
    public function target(): RefKind
    {
        return match ($this) {
            self::AttributedTo => RefKind::IntrusionSet,
            self::Targets => RefKind::Vulnerability,
            self::Uses => RefKind::AttackPattern,
        };
    }

    public function allowsSource(LinkSource $source): bool
    {
        return match ($this) {
            self::AttributedTo => $source === LinkSource::Observation,
            self::Targets, self::Uses => true,
        };
    }
}
