<?php

declare(strict_types=1);

namespace App\Data;

use App\Citations\Stance;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Finding that cites another. */
#[TypeScript]
final class CitedByData extends Data
{
    public function __construct(public string $code, public string $statement, public Stance $stance) {}
}
