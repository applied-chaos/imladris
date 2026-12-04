<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MergeData extends Data
{
    /** @param list<MergeMoveData> $moves */
    public function __construct(
        public string $id,
        public string $absorbed,
        public ObservationData $survivor,
        public RelationshipData $duplicate_of,
        #[DataCollectionOf(MergeMoveData::class)]
        public array $moves,
    ) {}
}
