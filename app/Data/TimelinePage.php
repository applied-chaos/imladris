<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One page of the timeline: `data` are items with a known time, oldest first; `unknown` (first page only, at most 200, `unknown_truncated` when more) are those without.
 * `truncated` is true when an Incident has more than the 5000 of each kind the timeline reads.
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
