<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What the Report leaves out, because a statement needs to be accepted and Supported to appear. */
#[TypeScript]
final class ReportOmittedData extends Data
{
    public function __construct(
        public int $findings_not_supported,
        public int $findings_refuted,
        public int $findings_unreviewed,
        public int $events_not_supported,
        public int $events_unreviewed,
    ) {}
}
