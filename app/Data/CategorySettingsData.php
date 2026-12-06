<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Every Category list for the Admin settings page, retired entries included. */
#[TypeScript]
final class CategorySettingsData extends Data
{
    /** @param  list<CategoryData>  $categories */
    public function __construct(
        #[DataCollectionOf(CategoryData::class)]
        public array $categories,
    ) {}
}
