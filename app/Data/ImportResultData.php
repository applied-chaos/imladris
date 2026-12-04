<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportResultData extends Data
{
    /** @param bool $already_imported true when this exact bundle is already loaded or queued; nothing was changed */
    public function __construct(public ImportData $batch, public bool $already_imported) {}
}
