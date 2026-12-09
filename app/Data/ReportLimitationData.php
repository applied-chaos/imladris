<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\ReportLimitationKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One reason to hold an Assertion loosely, stated so a reader needs nothing else to understand it. */
#[TypeScript]
final class ReportLimitationData extends Data
{
    public function __construct(
        public ReportLimitationKind $kind,
        public string $assertion,
        public string $statement,
        public string $detail,
    ) {}
}
