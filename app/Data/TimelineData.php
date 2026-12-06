<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Events in Clock Skew-applied time order; the Timeline is computed on every read and has no write routes. */
#[TypeScript]
final class TimelineData extends Data
{
    /**
     * @param  int  $total  Events in the Incident, before filtering
     * @param  int  $matched  Events passing the filter, before a `limit`/`offset` page is taken
     * @param  int  $uncited  Events without Evidence among the ones returned
     * @param  list<TimelineColumnData>  $columns  the columns shown, in order
     * @param  list<TimelineColumnData>  $available_columns
     * @param  list<EventData>  $events
     * @param  TimelineCountsData  $counts  what each filter option would match
     */
    public function __construct(
        public int $total,
        public int $matched,
        public int $uncited,
        #[DataCollectionOf(TimelineColumnData::class)]
        public array $columns,
        #[DataCollectionOf(TimelineColumnData::class)]
        public array $available_columns,
        #[DataCollectionOf(EventData::class)]
        public array $events,
        public TimelineCountsData $counts,
    ) {}
}
