<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One field of a list's filter grammar: `values` to pick from (empty when open-ended), else `hint`; `compares` takes `>=`, `<` and `a..b`. */
#[TypeScript]
final class FilterFieldData extends Data
{
    /** @param list<string> $values */
    public function __construct(
        public string $name,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $values,
        public string $hint,
        public bool $compares,
    ) {}
}
