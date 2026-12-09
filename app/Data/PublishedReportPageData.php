<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PublishedReportPageData extends Data
{
    public function __construct(public IncidentData $incident, public PublishedReportData $report) {}
}
