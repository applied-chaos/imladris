<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MergeMoveData extends Data
{
    /** @param list<MergeCollisionData> $collisions records that already exist on the survivor and merge into it */
    public function __construct(
        public string $name,
        public string $label,
        public int $count,
        #[DataCollectionOf(MergeCollisionData::class)]
        public array $collisions,
    ) {}
}
