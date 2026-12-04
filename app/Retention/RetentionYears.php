<?php

declare(strict_types=1);

namespace App\Retention;

use Carbon\CarbonImmutable;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Retention Periods an Incident can be given. */
#[TypeScript]
enum RetentionYears: int
{
    case One = 1;
    case Two = 2;
    case Three = 3;
    case Five = 5;

    public const self DEFAULT = self::Two;

    /** @return list<int> */
    public static function offered(): array
    {
        return array_map(static fn (self $y): int => $y->value, self::cases());
    }

    public function expiresFrom(CarbonImmutable $closedAt): CarbonImmutable
    {
        return $closedAt->addYearsNoOverflow($this->value);
    }
}
