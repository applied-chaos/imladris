<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionStatus;
use App\Assertions\Confidence;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use App\Search\SearchKind;
use App\Search\SearchMatch;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One search result; `title` is null with `content_withheld` when the caller may not read a Restricted Evidence Item the Observation cites. `type` is the key a `type` filter matches.
 * `time` is skew-corrected for Observations; only Assertions carry `confidence`, `disposition`, `review_status`, only Actions `status`; `incident_reference` is null for an Entity.
 */
#[TypeScript]
final class SearchHitData extends Data
{
    public function __construct(
        public SearchKind $kind,
        public string $id,
        public string $reference,
        public ?string $incident_reference,
        public ?string $title,
        public bool $content_withheld,
        public SearchMatch $matched,
        public ?string $type,
        public ?string $type_label,
        public ?TimelineTimeData $time,
        public ?Confidence $confidence,
        public ?Disposition $disposition,
        public ?ReviewStatus $review_status,
        public ?ActionStatus $status,
        public bool $retracted,
    ) {}
}
