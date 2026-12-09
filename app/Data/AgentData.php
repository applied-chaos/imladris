<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Principal;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Agent Principal. `active_tokens` counts tokens neither revoked nor expired; `open_runs` counts Runs not yet closed. */
#[TypeScript]
final class AgentData extends Data
{
    public function __construct(
        public string $id,
        public string $username,
        public string $display_name,
        public int $active_tokens,
        public int $open_runs,
        public string $created_at,
    ) {}

    public static function fromAgent(Principal $agent, int $activeTokens, int $openRuns): self
    {
        return new self($agent->id, $agent->username, $agent->effectiveName(), $activeTokens, $openRuns, $agent->created_at->toIso8601String());
    }
}
