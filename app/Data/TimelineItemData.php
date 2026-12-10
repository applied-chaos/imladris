<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionStatus;
use App\Assertions\Confidence;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use App\Timeline\ItemKind;
use App\Timeline\Track;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One Observation, Assertion or Action on the timeline; `title` is null with `content_withheld` when the caller may not read a Restricted Evidence Item the Observation cites.
 * `type` is the key a type filter matches; only Assertions carry `confidence`, `disposition`, `review_status`, only Actions `status`.
 */
#[TypeScript]
final class TimelineItemData extends Data
{
    /**
     * @param  list<TimelineEntityData>  $entities
     * @param  list<TimelineEvidenceData>  $evidence
     */
    public function __construct(
        public ItemKind $kind,
        public string $id,
        public string $reference,
        public string $incident_reference,
        public Track $track,
        public string $type,
        public string $type_label,
        public ?string $title,
        public bool $content_withheld,
        public TimelineTimeData $time,
        #[DataCollectionOf(TimelineEntityData::class)]
        public array $entities,
        #[DataCollectionOf(TimelineEvidenceData::class)]
        public array $evidence,
        public ?Confidence $confidence,
        public ?Disposition $disposition,
        public ?ReviewStatus $review_status,
        public ?ActionStatus $status,
        public bool $retracted,
    ) {}
}
