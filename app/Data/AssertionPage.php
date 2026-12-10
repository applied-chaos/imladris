<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Assertions ordered by reference; `next_cursor` is null on the last page. */
#[TypeScript]
final class AssertionPage extends Data
{
    /** @param list<AssertionData> $data */
    public function __construct(
        #[DataCollectionOf(AssertionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
