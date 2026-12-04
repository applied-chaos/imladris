<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Kind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Observation a Verdict is being added to, as the Add Verdict page shows it. */
#[TypeScript]
final class VerdictTargetData extends Data
{
    public function __construct(public string $code, public string $name, public Kind $kind) {}
}
