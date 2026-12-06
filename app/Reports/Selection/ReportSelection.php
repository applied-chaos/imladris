<?php

declare(strict_types=1);

namespace App\Reports\Selection;

/** `lenient` is for a prefill from an earlier Report, whose codes may no longer be eligible. */
final readonly class ReportSelection
{
    /**
     * @param  list<string>|null  $exclude
     * @param  list<string>|null  $findingOrder  eligible Finding codes in the Lead's order; unlisted ones follow by code
     */
    public function __construct(public ?array $exclude = null, public ?EventsMode $events = null, public bool $lenient = false, public ?array $findingOrder = null, public ?EventsLayout $layout = null) {}
}
