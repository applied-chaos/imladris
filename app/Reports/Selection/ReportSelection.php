<?php

declare(strict_types=1);

namespace App\Reports\Selection;

/** `lenient` is for a prefill from an earlier Report, whose codes may no longer be eligible. */
final readonly class ReportSelection
{
    /** @param  list<string>|null  $exclude */
    public function __construct(public ?array $exclude = null, public ?EventsMode $events = null, public bool $lenient = false) {}
}
