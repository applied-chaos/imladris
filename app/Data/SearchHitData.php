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
 * One search result. `title` is the Observation's summary, the Assertion's statement, the Action's summary, the Evidence Item's
 * path, the Entity's name or the Incident's title; it is null with `content_withheld` when the caller may not read a Restricted
 * Evidence Item the Observation cites (such an Observation is never a text match, only a reference or filter result). `type` is the
 * key a `type` filter matches. `time` is the interval of an Observation (skew-corrected, with a marker), Assertion or Action;
 * null for kinds with no time. Only Assertions carry `confidence`, `disposition` and `review_status`; only Actions carry `status`;
 * `retracted` is true for a retracted Observation. `incident_reference` is null for an Entity, which belongs to no Incident.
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
