<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Course of Action with its Citations and the Findings that cite it. */
#[TypeScript]
final class CourseOfActionDetailData extends Data
{
    /**
     * @param  list<CitationData>  $citations  oldest first
     * @param  list<string>  $cited_by  codes of the Findings citing this action
     */
    public function __construct(
        public CourseOfActionData $action,
        #[DataCollectionOf(CitationData::class)]
        public array $citations,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $cited_by,
    ) {}
}
