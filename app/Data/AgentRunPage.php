<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of Agent Runs, newest first; `next_cursor` is null on the last page. */
#[TypeScript]
final class AgentRunPage extends Data
{
    /** @param list<AgentRunData> $data */
    public function __construct(
        #[DataCollectionOf(AgentRunData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
