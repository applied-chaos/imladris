<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Every item the filter matches, not one page: statuses of those the reader may see in full, and how many are Restricted. */
#[TypeScript]
final class EvidenceCountsData extends Data
{
    public function __construct(
        public int $registered = 0,
        public int $pending = 0,
        public int $failed = 0,
        public int $restricted = 0,
    ) {}
}
