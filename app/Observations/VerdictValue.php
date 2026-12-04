<?php

declare(strict_types=1);

namespace App\Observations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** STIX `malware-result-ov` (ADR 0006, 0008). */
#[TypeScript]
enum VerdictValue: string
{
    case Malicious = 'malicious';
    case Suspicious = 'suspicious';
    case Benign = 'benign';
    case Unknown = 'unknown';
}
