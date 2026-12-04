<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the edit used a stale version; `current` is the stored Finding. */
#[TypeScript]
final class StaleFinding extends Data
{
    public function __construct(public string $message, public FindingData $current) {}
}
