<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\Problem;
use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SupportProblemData extends Data
{
    /** @param list<string> $path codes from the claim down to the broken link */
    public function __construct(
        public Problem $kind,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $path,
        public string $detail,
    ) {}
}
