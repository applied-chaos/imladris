<?php

declare(strict_types=1);

namespace App\Observations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `ocsf` carries a validated OCSF 1.10.0 event; `other` is a source nobody has mapped: a summary and the verbatim fields only. */
#[TypeScript]
enum ObservationKind: string
{
    case Ocsf = 'ocsf';
    case Other = 'other';
}
