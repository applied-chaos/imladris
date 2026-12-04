<?php

declare(strict_types=1);

namespace App\Records;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Permissible Actions Protocol, loosest to strictest (ADR 0019). */
#[TypeScript]
enum Pap: string
{
    case Clear = 'CLEAR';
    case Green = 'GREEN';
    case Amber = 'AMBER';
    case Red = 'RED';

    public function rank(): int
    {
        return match ($this) {
            self::Clear => 0,
            self::Green => 1,
            self::Amber => 2,
            self::Red => 3,
        };
    }
}
