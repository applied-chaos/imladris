<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceListData extends Data
{
    /** @param list<ReferenceItemData> $items */
    public function __construct(
        public bool $can_edit,
        public bool $can_propose,
        #[DataCollectionOf(ReferenceItemData::class)]
        public array $items,
        public int $total,
        public ReferenceCountsData $counts,
        public ?ReferenceSyncData $last_sync,
    ) {}
}
