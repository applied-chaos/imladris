<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OverviewStatsData extends Data
{
    public function __construct(
        public int $observations,
        public int $hosts,
        public int $ip_addresses,
        public int $evidence,
        public int $evidence_pending,
        public int $evidence_restricted,
        public int $findings,
        public int $findings_supported,
        public int $findings_unsupported,
        public int $findings_refuted,
        public int $events,
        public int $clock_skews,
        public int $review,
    ) {}
}
