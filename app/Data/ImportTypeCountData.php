<?php

declare(strict_types=1);

namespace App\Data;

use App\Imports\RecordType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportTypeCountData extends Data
{
    /** `review` counts the Review State of the records this Import created. */
    public function __construct(
        public RecordType $type,
        public int $records,
        public int $created,
        public int $matched,
        public ImportReviewCountsData $review,
    ) {}
}
