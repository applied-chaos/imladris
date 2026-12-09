<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the review queue page: the Incident and its first 200 Assertions that need a Reviewer, stale ones first, with whether more exist. */
#[TypeScript]
final class ReviewQueueData extends Data
{
    /**
     * @param  list<AssertionData>  $items
     * @param  list<RedactionReviewData>  $redactions  open redaction reviews: what a Purge may have left quoting removed content
     */
    public function __construct(
        public IncidentData $incident,
        #[DataCollectionOf(AssertionData::class)]
        public array $items,
        public bool $truncated,
        #[DataCollectionOf(RedactionReviewData::class)]
        public array $redactions,
    ) {}
}
