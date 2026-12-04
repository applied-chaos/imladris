<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the delete used a stale version; `current` is the stored Clock Skew. */
#[TypeScript]
final class StaleClockSkew extends Data
{
    public function __construct(public string $message, public SkewData $current) {}
}
