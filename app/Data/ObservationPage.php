<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ObservationPage extends Data
{
    /** @param list<ObservationData> $data */
    public function __construct(
        #[DataCollectionOf(ObservationData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
