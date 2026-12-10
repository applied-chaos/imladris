<?php

declare(strict_types=1);

namespace App\Data;

use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A linked or coverage Assertion still waiting for a Reviewer: not reviewed yet, or reviewed before something it rests on changed. */
#[TypeScript]
final class BriefingPendingReviewData extends Data
{
    public function __construct(public string $assertion, public Disposition $disposition, public ReviewStatus $review_status) {}
}
