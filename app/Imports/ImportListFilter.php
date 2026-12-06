<?php

declare(strict_types=1);

namespace App\Imports;

use App\Data\ImportData;

enum ImportListFilter: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';

    public static function of(ImportData $import): self
    {
        return $import->rolled_back_at !== null ? self::RolledBack : self::from($import->status->value);
    }
}
