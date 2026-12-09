<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Agent's tokens, oldest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class AgentTokenPage extends Data
{
    /** @param list<AgentTokenData> $data */
    public function __construct(
        #[DataCollectionOf(AgentTokenData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
