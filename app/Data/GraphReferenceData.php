<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GraphReferenceData extends Data
{
    /** @param string $field the referencing kind's field name; source holds the reference to target */
    public function __construct(
        public string $source,
        public string $field,
        public string $target,
    ) {}
}
