<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ExportStatus: string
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
