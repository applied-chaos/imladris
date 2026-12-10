<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\Capability;
use App\OpenApi\EnumList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The shared `incident` prop behind the Incident side navigation: which Incident, what the viewer holds on it, and the section counts. */
#[TypeScript]
final class IncidentNavigationData extends Data
{
    /** @param  list<Capability>  $capabilities */
    public function __construct(
        public string $reference,
        public string $title,
        #[EnumList(Capability::class), LiteralTypeScriptType('App.Incidents.Capability[]')]
        public array $capabilities,
        public SectionCountsData $counts,
    ) {}
}
