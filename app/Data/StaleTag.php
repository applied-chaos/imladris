<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the save used a stale version; `current` is the stored Tag. */
#[TypeScript]
final class StaleTag extends Data
{
    public function __construct(public string $message, public ManagedTagData $current) {}
}
