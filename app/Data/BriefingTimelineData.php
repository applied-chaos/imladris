<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The first `BriefingBuilder::TIMELINE_LIMIT` items of the Incident timeline inside the Investigation window, oldest first (the
 * timeline's own order, so a cursor can follow). `next_cursor` is the `cursor` of `/timeline?from=<window_from>&to=<window_until>` for the rest.
 */
#[TypeScript]
final class BriefingTimelineData extends Data
{
    /** @param list<TimelineItemData> $items */
    public function __construct(
        #[DataCollectionOf(TimelineItemData::class)]
        public array $items,
        public ?string $next_cursor,
    ) {}
}
