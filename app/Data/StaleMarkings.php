<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the change used a stale version; `current` holds the stored markings. */
#[TypeScript]
final class StaleMarkings extends Data
{
    public function __construct(public string $message, public MarkingsData $current) {}
}
