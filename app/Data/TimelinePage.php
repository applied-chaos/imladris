<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One page of the timeline: `data` are the items with a known time, oldest first; `unknown` are those with none, by reference
 * (sent with the first page only, at most 200, `unknown_truncated` when more exist). `truncated` is true when an Incident has more
 * Observations, Assertions or Actions than the timeline reads (5000 of each), so the view is incomplete.
 */
#[TypeScript]
final class TimelinePage extends Data
{
    /**
     * @param  list<TimelineItemData>  $data
     * @param  list<TimelineItemData>  $unknown
     */
    public function __construct(
        #[DataCollectionOf(TimelineItemData::class)]
        public array $data,
        #[DataCollectionOf(TimelineItemData::class)]
        public array $unknown,
        public bool $unknown_truncated,
        public bool $truncated,
        public ?string $next_cursor,
    ) {}
}
