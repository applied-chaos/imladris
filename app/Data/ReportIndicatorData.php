<?php

declare(strict_types=1);

namespace App\Data;

use App\Indicators\PatternType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Indicator in a Report's appendix (ADR 0033): accepted, Supported and within the ceiling, footnoted like a Finding. */
#[TypeScript]
final class ReportIndicatorData extends Data
{
    /**
     * @param  list<string>  $indicator_types
     * @param  list<int>  $footnotes  numbers into the Report's footnotes
     */
    public function __construct(
        public string $code,
        public string $name,
        public PatternType $pattern_type,
        public string $pattern,
        public string $valid_from,
        public ?string $valid_until,
        public array $indicator_types,
        public ?int $confidence,
        public array $footnotes,
    ) {}
}
