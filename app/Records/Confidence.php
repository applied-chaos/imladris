<?php

declare(strict_types=1);

namespace App\Records;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The STIX 2.1 confidence scale: None 0, Low 1-29, Med 30-69, High 70-100. */
#[TypeScript]
enum Confidence: string
{
    case None = 'none';
    case Low = 'low';
    case Med = 'med';
    case High = 'high';

    public static function label(?int $score): ?self
    {
        return match (true) {
            $score === null => null,
            $score === 0 => self::None,
            $score < 30 => self::Low,
            $score < 70 => self::Med,
            default => self::High,
        };
    }
}
