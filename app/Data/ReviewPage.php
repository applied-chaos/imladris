<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReviewPage extends Data
{
    /** @param list<ReviewData> $data */
    public function __construct(
        #[DataCollectionOf(ReviewData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
