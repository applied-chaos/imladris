<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Observation the Import created that probably names the same thing as an existing one; open Merge to resolve. */
#[TypeScript]
final class ImportDuplicateData extends Data
{
    public function __construct(public string $code, public string $of, public string $value) {}
}
