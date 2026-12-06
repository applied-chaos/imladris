<?php

declare(strict_types=1);

namespace App\Data;

use App\Filters\FilterList;
use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `filters` is set on Timeline filters, `query` (filter grammar) on every other list. */
#[TypeScript]
final class SavedFilterData extends Data
{
    /** @param list<string> $columns */
    public function __construct(
        public string $id,
        public string $name,
        public FilterList $list,
        public ?TimelineFilterData $filters,
        public ?string $query,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $columns,
        public string $saved_by,
        public string $saved_at,
        public int $version,
    ) {}
}
