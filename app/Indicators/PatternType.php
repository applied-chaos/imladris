<?php

declare(strict_types=1);

namespace App\Indicators;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The STIX `pattern-type-ov` values (ADR 0033). Only `stix` and `pcre` are checked; the rest are stored opaque. */
#[TypeScript]
enum PatternType: string
{
    case Stix = 'stix';
    case Pcre = 'pcre';
    case Sigma = 'sigma';
    case Yara = 'yara';
    case Snort = 'snort';
    case Suricata = 'suricata';

    /** The `pattern_version` a type carries unless one is given. */
    public function defaultVersion(): ?string
    {
        return $this === self::Stix ? '2.1' : null;
    }
}
