<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A place in an Evidence Item an item rests on: open it with `reference` as the cited range. `observation` is the Observation that cites it. */
#[TypeScript]
final class TimelineEvidenceData extends Data
{
    public function __construct(public string $observation, public string $evidence_item_id, public string $evidence_reference, public string $reference) {}
}
