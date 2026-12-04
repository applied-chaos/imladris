<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MergeCollisionData extends Data
{
    public function __construct(public string $absorbed, public string $survivor) {}
}
