<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PublishedReportSummaryData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $as_of,
        public string $published_by,
        public string $published_at,
        public string $digest,
        public int $conclusions,
        public int $limitations,
    ) {}
}
