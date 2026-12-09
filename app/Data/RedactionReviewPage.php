<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Incident's redaction reviews, oldest first. */
#[TypeScript]
final class RedactionReviewPage extends Data
{
    /** @param list<RedactionReviewData> $data */
    public function __construct(
        #[DataCollectionOf(RedactionReviewData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
