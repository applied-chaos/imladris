<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MergeRecordData extends Data
{
    public function __construct(
        public string $id,
        public string $survivor,
        public string $absorbed,
        public string $duplicate_of,
        public string $merged_by,
        public string $merged_at,
        public bool $reversed,
        public ?string $reversed_by,
        public ?string $reversed_at,
    ) {}
}
