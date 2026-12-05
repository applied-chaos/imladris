<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ActionCountsData extends Data
{
    public function __construct(public int $all, public int $planned, public int $in_progress, public int $done, public int $abandoned) {}
}
