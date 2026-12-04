<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the approval used a stale version; `current` is the stored Report. */
#[TypeScript]
final class StaleReport extends Data
{
    public function __construct(public string $message, public ReportData $current) {}
}
