<?php

declare(strict_types=1);

namespace App\Data;

use App\Reviews\ReviewDecision;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Reviewer's decision on one Revision. Later Reviews supersede earlier ones, which stay. `superseded_by` is the reference of the Assertion that replaces it. */
#[TypeScript]
final class ReviewData extends Data
{
    public function __construct(
        public string $id,
        public string $revision_id,
        public int $revision_number,
        public ReviewDecision $decision,
        public string $rationale,
        public string $reviewed_by,
        public ?string $superseded_by,
        public string $recorded_at,
    ) {}
}
