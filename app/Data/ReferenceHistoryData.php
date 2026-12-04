<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceHistoryData extends Data
{
    public function __construct(public string $at, public string $by, public string $text) {}
}
