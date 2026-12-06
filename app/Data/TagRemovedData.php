<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Tag was deleted; `uses_removed` live records lost it. */
#[TypeScript]
final class TagRemovedData extends Data
{
    public function __construct(public int $uses_removed) {}
}
