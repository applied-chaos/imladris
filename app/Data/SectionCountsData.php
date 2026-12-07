<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The numbers beside the Incident section links; `review` counts proposed claims. */
#[TypeScript]
final class SectionCountsData extends Data
{
    public function __construct(public int $observations, public int $evidence, public int $findings, public int $events, public int $review, public int $indicators, public int $actions) {}
}
