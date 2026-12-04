<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceSyncData extends Data
{
    /** @param array<string, int> $counts */
    public function __construct(
        public string $source,
        public string $at,
        #[LiteralTypeScriptType('Record<string, number>')]
        public array $counts,
    ) {}
}
