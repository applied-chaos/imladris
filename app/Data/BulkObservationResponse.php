<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Per-item results of a bulk submission, in request order; the HTTP status is 200 whatever the items' outcomes. */
#[TypeScript]
final class BulkObservationResponse extends Data
{
    /** @param list<ObservationResult> $results */
    public function __construct(
        #[DataCollectionOf(ObservationResult::class)]
        public array $results,
        public int $created,
        public int $duplicates,
        public int $failed,
    ) {}
}
