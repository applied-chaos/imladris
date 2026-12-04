<?php

declare(strict_types=1);

namespace App\Records;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Traffic Light Protocol 2.0, loosest to strictest (ADR 0019). */
#[TypeScript]
enum Tlp: string
{
    case Clear = 'CLEAR';
    case Green = 'GREEN';
    case Amber = 'AMBER';
    case AmberStrict = 'AMBER+STRICT';
    case Red = 'RED';

    public function rank(): int
    {
        return match ($this) {
            self::Clear => 0,
            self::Green => 1,
            self::Amber => 2,
            self::AmberStrict => 3,
            self::Red => 4,
        };
    }
}
