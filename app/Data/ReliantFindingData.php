<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Finding whose support runs through the claim under review. */
#[TypeScript]
final class ReliantFindingData extends Data
{
    public function __construct(public string $code, public string $statement) {}
}
