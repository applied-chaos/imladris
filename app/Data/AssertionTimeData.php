<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** When the claimed thing happened (ADR 0046): UTC instants; null is unknown, never filled in. */
#[TypeScript]
final class AssertionTimeData extends Data
{
    public function __construct(public ?string $earliest, public ?string $latest) {}
}
