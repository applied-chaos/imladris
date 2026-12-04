<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the save used a stale version; `current` is the stored period as the console lists it. */
#[TypeScript]
final class StaleRetention extends Data
{
    public function __construct(public string $message, public ClosedIncidentData $current) {}
}
