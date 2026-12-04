<?php

declare(strict_types=1);

namespace App\Imports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where an Import is: large bundles wait in `queued` for a worker; a bundle that fails validation ends `failed` and changes nothing. */
#[TypeScript]
enum ImportRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function finished(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }
}
