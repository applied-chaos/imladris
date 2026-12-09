<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the Timeline page: the Incident, the first 500 placed items (and every unknown-time item up to 200), and the filters in force. */
#[TypeScript]
final class TimelinePageData extends Data
{
    public function __construct(public IncidentData $incident, public TimelinePage $timeline, public TimelineFiltersData $filters) {}
}
