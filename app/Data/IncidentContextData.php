<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Incident every Incident page sits in, shared to all of them as the `incident` Inertia prop. */
#[TypeScript]
final class IncidentContextData extends Data
{
    public function __construct(public IncidentData $incident, public SectionCountsData $counts) {}
}
