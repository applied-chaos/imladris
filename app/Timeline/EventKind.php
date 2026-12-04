<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum EventKind: string
{
    case Authentication = 'authentication';
    case Execution = 'execution';
    case Network = 'network';
    case File = 'file';
    case Other = 'other';
    case IncidentStatus = 'incident_status';
}
