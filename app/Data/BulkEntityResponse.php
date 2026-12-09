<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Per-item results of a bulk Entity import, in request order; the HTTP status is 200 whatever the items' outcomes. */
#[TypeScript]
final class BulkEntityResponse extends Data
{
    /** @param list<BulkEntityResult> $results */
    public function __construct(
        #[DataCollectionOf(BulkEntityResult::class)]
        public array $results,
        public int $created,
        public int $existing,
        public int $failed,
    ) {}
}
