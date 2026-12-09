<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What stands behind one linked Assertion: the references (never content or bytes) of its supporting Observations and Evidence Items; `withheld_evidence` counts Items this caller may not see (Restricted, or originals without `evidence.read`). */
#[TypeScript]
final class BriefingSupportData extends Data
{
    /**
     * @param  list<string>  $observations
     * @param  list<string>  $evidence
     */
    public function __construct(
        public string $assertion,
        public array $observations,
        public array $evidence,
        public int $withheld_evidence,
    ) {}
}
