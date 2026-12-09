<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Published Report: exactly what was stored when it was published, with its digests (SHA-256 of the JSON text and of the Markdown). */
#[TypeScript]
final class PublishedReportData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident_reference,
        public string $as_of,
        public string $published_by,
        public string $published_at,
        public string $digest,
        public string $markdown_digest,
        public ReportData $report,
        public string $markdown,
    ) {}
}
