<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `members` is filled only for a Lead, who manages the named members. `can_manage` is a person who is a Lead,
 * `can_write` an Analyst or above, and both are false once the Incident is closed.
 */
#[TypeScript]
final class EvidenceDetailPageData extends Data
{
    /**
     * @param  list<CustodyEntryData>  $custody
     * @param  list<EvidenceMemberData>  $members
     */
    public function __construct(
        #[LiteralTypeScriptType('App.Data.EvidenceData | App.Data.RestrictedEvidenceData')]
        public EvidenceData|RestrictedEvidenceData $evidence,
        #[DataCollectionOf(CustodyEntryData::class)]
        public array $custody,
        #[DataCollectionOf(EvidenceMemberData::class)]
        public array $members,
        public bool $can_write,
        public bool $can_manage,
        public int $threshold_bytes,
        public EvidenceCitedByData $cited_by,
    ) {}
}
