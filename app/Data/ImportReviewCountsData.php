<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportReviewCountsData extends Data
{
    public function __construct(public int $proposed, public int $accepted, public int $rejected) {}
}
