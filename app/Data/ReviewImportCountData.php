<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Proposed claims created by one Import. */
#[TypeScript]
final class ReviewImportCountData extends Data
{
    public function __construct(public string $import_code, public int $count) {}
}
