<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class NvdImportedData extends Data
{
    /** @param list<ReferenceItemData> $items */
    public function __construct(
        #[DataCollectionOf(ReferenceItemData::class)]
        public array $items,
    ) {}
}
