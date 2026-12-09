<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Purges, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class PurgePage extends Data
{
    /** @param list<PurgeData> $data */
    public function __construct(
        #[DataCollectionOf(PurgeData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
