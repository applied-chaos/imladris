<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `may_loosen` is the Markings rule: only a human Lead may pick markings looser than the Incident default. */
#[TypeScript]
final class EvidenceNewPageData extends Data
{
    /** @param list<EvidenceMemberData> $members */
    public function __construct(
        #[DataCollectionOf(EvidenceMemberData::class)]
        public array $members,
        public int $threshold_bytes,
        public bool $may_loosen,
    ) {}
}
