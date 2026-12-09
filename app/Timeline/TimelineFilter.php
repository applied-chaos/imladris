<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Assertions\Confidence;
use App\Entities\Entity;
use App\Reviews\ReviewStatus;
use Carbon\CarbonImmutable;

/**
 * What narrows a timeline. `type` is the item's `type` key (an OCSF class name, an Assertion type or an Action purpose);
 * `confidence` and `review_status` exist only on Assertions, so setting either leaves out Observations and Actions. `from` and `to`
 * keep placed items whose interval overlaps the window; items with no known time are never placed, so the window does not touch them.
 */
final readonly class TimelineFilter
{
    public function __construct(
        public ?Entity $entity = null,
        public ?ItemKind $kind = null,
        public ?Track $track = null,
        public ?string $type = null,
        public ?Confidence $confidence = null,
        public ?ReviewStatus $reviewStatus = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?CarbonImmutable $asOf = null,
    ) {}
}
