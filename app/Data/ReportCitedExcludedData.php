<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportCitedExcludedData extends Data
{
    /** @param  list<string>  $cited_by */
    public function __construct(public string $code, public array $cited_by) {}
}
