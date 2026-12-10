<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Data\TimelineItemData;
use Generator;

/** One kind's rows being read for a page: where the reader has got to (`$last`, a stored instant in microseconds) and how far skew can move an item. */
final class TimelineStream
{
    /** @param Generator<int, array{int, TimelineItemData|null}> $rows each row's stored instant and its item if it passes the filter */
    public function __construct(public readonly Generator $rows, public readonly int $slack, public ?int $last = null) {}

    /** The earliest effective instant a row not yet read can have; the minimum integer before the first row is read. */
    public function bound(): int
    {
        return $this->last === null ? PHP_INT_MIN : $this->last - $this->slack;
    }
}
