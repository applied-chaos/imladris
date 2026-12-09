<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A recorded Review and the Assertion it now stands on. */
#[TypeScript]
final class ReviewResult extends Data
{
    public function __construct(public ReviewData $review, public AssertionData $assertion) {}
}
