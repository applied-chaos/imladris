<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportEligibleItemData extends Data
{
    public function __construct(public string $code, public string $label, public bool $selected, public bool $highlighted) {}
}
