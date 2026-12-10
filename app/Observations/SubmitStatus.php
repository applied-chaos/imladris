<?php

declare(strict_types=1);

namespace App\Observations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What happened to one submitted Observation: stored now, already there (same content, any key), or refused. */
#[TypeScript]
enum SubmitStatus: string
{
    case Created = 'created';
    case Duplicate = 'duplicate';
    case Error = 'error';
}
