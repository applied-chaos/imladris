<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PreviewData extends Data
{
    /** @param list<string> $lines */
    public function __construct(
        public ?string $filename,
        public int $start,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $lines,
        public int $total_lines,
    ) {}
}
