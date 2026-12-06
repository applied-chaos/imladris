<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SystemTagsPageData extends Data
{
    /** @param  list<ManagedTagData>  $tags */
    public function __construct(
        #[DataCollectionOf(ManagedTagData::class)]
        public array $tags,
    ) {}
}
