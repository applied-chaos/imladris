<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Action's Revisions, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class ActionRevisionPage extends Data
{
    /** @param list<ActionRevisionData> $data */
    public function __construct(
        #[DataCollectionOf(ActionRevisionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
