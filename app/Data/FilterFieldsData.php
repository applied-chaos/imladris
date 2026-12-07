<?php

declare(strict_types=1);

namespace App\Data;

use App\Filters\FilterList;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The fields a list's filter grammar understands, from its registry. */
#[TypeScript]
final class FilterFieldsData extends Data
{
    /** @param list<FilterFieldData> $fields */
    public function __construct(
        public FilterList $list,
        #[DataCollectionOf(FilterFieldData::class)] public array $fields,
    ) {}
}
