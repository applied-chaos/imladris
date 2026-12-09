<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Investigation Revisions, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class InvestigationRevisionPage extends Data
{
    /** @param list<InvestigationRevisionData> $data */
    public function __construct(
        #[DataCollectionOf(InvestigationRevisionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
