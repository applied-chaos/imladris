<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A live claim by someone else that points at a record the Import created. */
#[TypeScript]
final class ImportDependentData extends Data
{
    public function __construct(
        public string $claim,
        public string $kind,
        public string $author,
        public string $author_kind,
        public string $cites,
        public string $effect,
    ) {}
}
