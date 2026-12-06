<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Everything the Timeline page renders on first load. */
#[TypeScript]
final class TimelinePageData extends Data
{
    /**
     * @param  list<SavedFilterData>  $saved_filters
     * @param  bool  $can_write  Analyst or above: may add Events and save filters
     * @param  ?EventDetailData  $event  the Event named by `?event=`, null when none or not in this Incident
     */
    public function __construct(
        public TimelineData $timeline,
        public TimelineFilterData $filter,
        #[DataCollectionOf(SavedFilterData::class)]
        public array $saved_filters,
        public bool $can_write,
        public ?EventDetailData $event = null,
    ) {}
}
