<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Proposed claims across every open Incident the caller may review in. */
#[TypeScript]
final class ReviewTotalData extends Data
{
    public function __construct(public int $count) {}
}
