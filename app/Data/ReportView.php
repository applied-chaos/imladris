<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A report in both forms, with the digests a Published Report of it would carry. */
#[TypeScript]
final class ReportView extends Data
{
    public function __construct(public ReportData $report, public string $markdown, public string $digest, public string $markdown_digest) {}
}
