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
    case VariantOf = 'variant-of';

    /** @return list<array{RefKind, RefKind}> every (source, target) pair of kinds this type may join */
    public function pairs(): array
    {
        $software = [RefKind::Malware, RefKind::Tool];

        return match ($this) {
            self::Uses => [
                ...self::cross([RefKind::IntrusionSet, RefKind::ThreatActor], [RefKind::AttackPattern, ...$software]),
                ...self::cross($software, [RefKind::AttackPattern]),
            ],
            self::AttributedTo => self::cross([RefKind::ThreatActor], [RefKind::IntrusionSet]),
            self::VariantOf => self::cross([RefKind::Malware], [RefKind::Malware]),
        };
    }

    public function allows(RefKind $source, RefKind $target): bool
    {
        return in_array([$source, $target], $this->pairs(), true);
    }

    /**
     * @param  list<RefKind>  $sources
     * @param  list<RefKind>  $targets
     * @return list<array{RefKind, RefKind}>
     */
    private static function cross(array $sources, array $targets): array
    {
        $pairs = [];
        foreach ($sources as $source) {
            foreach ($targets as $target) {
                $pairs[] = [$source, $target];
            }
        }

        return $pairs;
    }
}
