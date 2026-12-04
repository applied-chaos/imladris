<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StatusPageData extends Data
{
    /**
     * @param  list<StatusChangeData>  $history  newest first
     * @param  list<int>  $allowed_years
     */
    public function __construct(
        #[DataCollectionOf(StatusChangeData::class)]
        public array $history,
        public bool $can_change,
        public int $default_years,
        public array $allowed_years,
    ) {}
}
