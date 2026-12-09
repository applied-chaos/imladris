<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\Confidence;
use App\Reviews\ReviewStatus;
use App\Timeline\ItemKind;
use App\Timeline\Track;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The filters a timeline page was opened with, as the form shows them. */
#[TypeScript]
final class TimelineFiltersData extends Data
{
    public function __construct(
        public ?string $entity,
        public ?ItemKind $kind,
        public ?Track $track,
        public ?string $type,
        public ?Confidence $confidence,
        public ?ReviewStatus $review_status,
        public ?string $from,
        public ?string $to,
        public ?string $as_of,
    ) {}
}
