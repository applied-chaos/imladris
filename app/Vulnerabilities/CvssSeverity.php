<?php

declare(strict_types=1);

namespace App\Vulnerabilities;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The qualitative rating of a CVSS base score, as FIRST defines it for versions 3.x. */
#[TypeScript]
enum CvssSeverity: string
{
    case None = 'none';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public static function of(float $score): self
    {
        return match (true) {
            $score <= 0.0 => self::None,
            $score < 4.0 => self::Low,
            $score < 7.0 => self::Medium,
            $score < 9.0 => self::High,
            default => self::Critical,
        };
    }
}
