<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** STIX relationship types allowed between Reference Data items. */
#[TypeScript]
enum RelationType: string
{
    case Uses = 'uses';
    case AttributedTo = 'attributed-to';

    /** @return list<RefKind> */
    public function sourceKinds(): array
    {
        return match ($this) {
            self::Uses => [RefKind::IntrusionSet, RefKind::ThreatActor],
            self::AttributedTo => [RefKind::ThreatActor],
        };
    }

    public function targetKind(): RefKind
    {
        return match ($this) {
            self::Uses => RefKind::AttackPattern,
            self::AttributedTo => RefKind::IntrusionSet,
        };
    }

    public function allows(RefKind $source, RefKind $target): bool
    {
        return in_array($source, $this->sourceKinds(), true) && $target === $this->targetKind();
    }
}
