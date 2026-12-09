<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The Incident timeline inside the Investigation's window, newest first, at most `BriefingBuilder::TIMELINE_LIMIT` items. When
 * `older_available`, ask `/timeline?to=<older_than>` for the rest; `truncated` is the timeline's own cap on a very large Incident.
 */
#[TypeScript]
final class BriefingTimelineData extends Data
{
    /** @param list<TimelineItemData> $items */
    public function __construct(
        #[DataCollectionOf(TimelineItemData::class)]
        public array $items,
        public bool $older_available,
        public ?string $older_than,
        public bool $truncated,
    ) {}
}
