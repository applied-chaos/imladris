<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Distinct Evidence Objects behind the supporting Observations; `single_source` warns of high confidence resting on one Evidence Object or fewer. */
#[TypeScript]
final class IndependentSupportData extends Data
{
    public function __construct(
        public int $evidence_objects,
        public int $supporting_observations,
        public bool $single_source,
    ) {}
}
