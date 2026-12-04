<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Incidents\Incident;
use App\Stix\StixMapper;
use App\Stix\StixSettings;

/** The Timeline as a STIX 2.1 bundle, through the mapper the Incident export uses (ADR 0021). */
final readonly class StixRenderer implements Renderer
{
    public function __construct(private StixMapper $mapper) {}

    public function render(ExportContext $ctx): string
    {
        $incident = Incident::query()->where('code', $ctx->incidentCode)->firstOrFail();

        return $this->mapper->timeline($incident, new StixSettings($ctx->ceiling), $ctx->events, $ctx->options->includeCitations)->json();
    }
}
