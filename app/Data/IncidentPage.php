<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Incidents the caller may see, ordered by reference; `next_cursor` is null on the last page. */
#[TypeScript]
final class IncidentPage extends Data
{
    /** @param list<IncidentData> $data */
    public function __construct(
        #[DataCollectionOf(IncidentData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
