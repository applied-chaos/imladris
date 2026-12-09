<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Assertions\Confidence;
use App\Entities\Entity;
use App\Reviews\ReviewStatus;
use Carbon\CarbonImmutable;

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
