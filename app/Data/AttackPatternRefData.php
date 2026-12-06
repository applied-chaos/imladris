<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AttackPatternRefData extends Data
{
    public function __construct(public string $attack_id, public string $name) {}
}
