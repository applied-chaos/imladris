<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\TimelineItemData;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One kind's rows for an Incident's timeline, readable in order of their stored instant (`$raw`, then `$number`) so a page
 * never needs more than itself and the skew window in memory.
 */
final readonly class TimelineSource
{
    /**
     * @param  Closure(bool): Builder<*>  $query  the filtered rows, selecting the table's columns; `true` adds the time-window narrowing
     * @param  Closure(Collection<int, *>): list<TimelineItemData>  $build  items for the rows (a row it cannot show gets none)
     * @param  literal-string  $raw  SQL for the stored instant: the earliest bound, else the latest; null when the time is unknown
     * @param  literal-string  $number  SQL for the reference number
     * @param  int  $slackSeconds  how far a Clock-skew Correction can move an item from its stored instant
     */
    public function __construct(
        public ItemKind $kind,
        public Closure $query,
        public Closure $build,
        public string $raw,
        public string $number,
        public int $slackSeconds,
    ) {}
}
