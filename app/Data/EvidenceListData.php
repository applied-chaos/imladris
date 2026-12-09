<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the Evidence list page: the Incident, its first 200 Items by reference, and whether more exist. */
#[TypeScript]
final class EvidenceListData extends Data
{
    /** @param list<EvidenceItemData> $items */
    public function __construct(
        public IncidentData $incident,
        #[DataCollectionOf(EvidenceItemData::class)]
        public array $items,
        public bool $truncated,
    ) {}
}
