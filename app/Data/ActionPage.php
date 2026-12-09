<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Actions, by reference; `next_cursor` is null on the last page. */
#[TypeScript]
final class ActionPage extends Data
{
    /** @param list<ActionData> $data */
    public function __construct(
        #[DataCollectionOf(ActionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
