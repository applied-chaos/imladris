<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum EvidenceType: string
{
    case File = 'file';
    case LogExtract = 'log_extract';
    case CommandOutput = 'command_output';
    case Screenshot = 'screenshot';
    case WrittenObservation = 'written_observation';
}
