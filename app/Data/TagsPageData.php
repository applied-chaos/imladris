<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `can_manage` is true for a Lead who is a person on an open Incident; system-wide Tags are never editable here. */
#[TypeScript]
final class TagsPageData extends Data
{
    /** @param  list<ManagedTagData>  $tags */
    public function __construct(
        #[DataCollectionOf(ManagedTagData::class)]
        public array $tags,
        public bool $can_manage,
    ) {}
}
