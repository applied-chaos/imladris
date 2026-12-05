<?php

declare(strict_types=1);

namespace App\Indicators;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** STIX 2.1 `indicator-type-ov`. */
#[TypeScript]
enum IndicatorType: string
{
    case AnomalousActivity = 'anomalous-activity';
    case Anonymization = 'anonymization';
    case Benign = 'benign';
    case Compromised = 'compromised';
    case MaliciousActivity = 'malicious-activity';
    case Attribution = 'attribution';
    case Unknown = 'unknown';
}
