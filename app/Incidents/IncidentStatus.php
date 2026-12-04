<?php

declare(strict_types=1);

namespace App\Incidents;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum IncidentStatus: string
{
    case Open = 'open';
    case Contained = 'contained';
    case Eradicated = 'eradicated';
    case Recovered = 'recovered';
    case Closed = 'closed';
}
