<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Proposed claims by one Agent. */
#[TypeScript]
final class ReviewAgentCountData extends Data
{
    public function __construct(public string $name, public int $count) {}
}
