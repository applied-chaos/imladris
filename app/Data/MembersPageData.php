<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `tokens` is empty unless the viewer is a person who is at least Analyst (`can_tokens`); `can_mint_tokens` is false once the Incident is closed, when revoking still works. */
#[TypeScript]
final class MembersPageData extends Data
{
    /**
     * @param  list<MemberRowData>  $members
     * @param  list<AgentTokenData>  $tokens
     */
    public function __construct(
        #[DataCollectionOf(MemberRowData::class)]
        public array $members,
        #[DataCollectionOf(AgentTokenData::class)]
        public array $tokens,
        public bool $can_manage,
        public bool $can_tokens,
        public bool $can_mint_tokens,
    ) {}
}
