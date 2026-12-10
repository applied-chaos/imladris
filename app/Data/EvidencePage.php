<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Incident's Evidence Items, ordered by reference. */
#[TypeScript]
final class EvidencePage extends Data
{
    /** @param list<EvidenceItemData> $data */
    public function __construct(
        #[DataCollectionOf(EvidenceItemData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
