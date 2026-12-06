<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A record left out of the Report that an included statement still cites, so it stays in the footnotes. */
#[TypeScript]
final class ReportCitedExcludedData extends Data
{
    /** @param  list<string>  $cited_by */
    public function __construct(public string $code, public array $cited_by) {}
}
