<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Indicator with its Citations and the Findings that cite it. */
#[TypeScript]
final class IndicatorDetailData extends Data
{
    /**
     * @param  list<CitationData>  $citations  oldest first
     * @param  list<string>  $cited_by  codes of the Findings citing this Indicator
     */
    public function __construct(
        public IndicatorData $indicator,
        #[DataCollectionOf(CitationData::class)]
        public array $citations,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $cited_by,
    ) {}
}
