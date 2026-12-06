<?php

declare(strict_types=1);

namespace App\Reports\Selection;

/**
 * What a Lead chose to leave out of a Report (ADR 0037). Null `exclude` and `events` mean "the defaults"; `lenient`
 * (a prefill from an earlier Report) ignores codes that are no longer eligible instead of refusing them.
 */
final readonly class ReportSelection
{
    /** @param  list<string>|null  $exclude */
    public function __construct(public ?array $exclude = null, public ?EventsMode $events = null, public bool $lenient = false) {}
}
