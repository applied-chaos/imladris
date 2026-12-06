<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReportStatementHtmlData extends Data
{
    public function __construct(
        public string $code,
        public string $detail_html,
    ) {}
}
