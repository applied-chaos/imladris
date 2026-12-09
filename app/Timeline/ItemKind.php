<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a timeline item is a view of. The timeline is a projection of these records, never a source of truth. */
#[TypeScript]
enum ItemKind: string
{
    case Observation = 'observation';
    case Assertion = 'assertion';
    case Action = 'action';

    /** Position among items at the same instant, so ordering is total. */
    public function order(): int
    {
        return match ($this) {
            self::Observation => 0,
            self::Assertion => 1,
            self::Action => 2,
        };
    }
}
