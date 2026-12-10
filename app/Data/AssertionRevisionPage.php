<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Assertion's Revisions, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class AssertionRevisionPage extends Data
{
    /** @param list<AssertionRevisionData> $data */
    public function __construct(
        #[DataCollectionOf(AssertionRevisionData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
