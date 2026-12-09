<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of the Estate overview ordered by Entity reference; `next_cursor` is null on the last page. */
#[TypeScript]
final class EstatePage extends Data
{
    /** @param list<EstateRowData> $data */
    public function __construct(
        #[DataCollectionOf(EstateRowData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
