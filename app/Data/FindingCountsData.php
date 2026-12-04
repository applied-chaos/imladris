<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How many of an Incident's Findings fall in each support filter. */
#[TypeScript]
final class FindingCountsData extends Data
{
    public function __construct(public int $all, public int $supported, public int $unsupported, public int $refuted, public int $cycle) {}
}
