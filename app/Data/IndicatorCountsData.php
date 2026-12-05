<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class IndicatorCountsData extends Data
{
    public function __construct(public int $all, public int $current, public int $expired) {}
}
