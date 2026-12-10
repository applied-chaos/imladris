<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Incident's Clock-skew Corrections, oldest first. */
#[TypeScript]
final class ClockSkewCorrectionPage extends Data
{
    /** @param list<ClockSkewCorrectionData> $data */
    public function __construct(
        #[DataCollectionOf(ClockSkewCorrectionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
