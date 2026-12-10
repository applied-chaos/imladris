<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the change used a stale version; `current` is the stored correction. */
#[TypeScript]
final class StaleClockSkewCorrection extends Data
{
    public function __construct(public string $message, public ClockSkewCorrectionData $current, public string $code = 'version.stale') {}
}
