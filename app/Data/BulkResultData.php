<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BulkResultData extends Data
{
    public function __construct(public int $matched, public int $changed, public int $skipped) {}
}
