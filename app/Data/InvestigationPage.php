<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Investigations, by reference; `next_cursor` is null on the last page. */
#[TypeScript]
final class InvestigationPage extends Data
{
    /** @param list<InvestigationData> $data */
    public function __construct(
        #[DataCollectionOf(InvestigationData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
