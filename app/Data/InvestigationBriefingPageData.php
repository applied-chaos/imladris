<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of one Investigation's page: the Incident and the same Briefing an Agent reads. */
#[TypeScript]
final class InvestigationBriefingPageData extends Data
{
    public function __construct(public IncidentData $incident, public BriefingData $briefing) {}
}
