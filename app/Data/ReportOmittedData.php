<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the Report leaves out: a statement needs to be accepted and Supported to appear, and records above the Export
 * Ceiling stay out (`above_ceiling` counts statements, `citations_withheld` the cited records, Restricted Evidence included).
 */
#[TypeScript]
final class ReportOmittedData extends Data
{
    public function __construct(
        public int $findings_not_supported,
        public int $findings_refuted,
        public int $findings_unreviewed,
        public int $events_not_supported,
        public int $events_unreviewed,
        public int $above_ceiling,
        public int $citations_withheld,
        public int $actions_not_supported = 0,
        public int $actions_abandoned = 0,
        public int $actions_unreviewed = 0,
        public int $indicators_not_supported = 0,
        public int $indicators_unreviewed = 0,
        public int $excluded_by_selection = 0,
    ) {}
}
