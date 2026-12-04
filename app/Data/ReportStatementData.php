<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Finding or an Event in a Report. Every statement has at least one footnote. */
#[TypeScript]
final class ReportStatementData extends Data
{
    /**
     * @param  string|null  $time  Events only, Clock Skew applied
     * @param  list<int>  $footnotes  numbers into the Report's footnotes
     */
    public function __construct(
        public string $code,
        public string $text,
        public string $detail,
        public ?string $time,
        public ?int $confidence,
        public array $footnotes,
    ) {}
}
