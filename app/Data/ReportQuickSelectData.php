<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\Selection\QuickSelectKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportQuickSelectData extends Data
{
    /** @param  list<string>  $codes */
    public function __construct(public QuickSelectKind $kind, public string $name, public array $codes) {}
}
