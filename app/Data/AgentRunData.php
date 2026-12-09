<?php

declare(strict_types=1);

namespace App\Data;

use App\Agents\AgentRun;
use App\Agents\RunClosure;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Agent Run; `closed_at` and `close_reason` are null while it is open. */
#[TypeScript]
final class AgentRunData extends Data
{
    /** @param list<string> $tools */
    public function __construct(
        public string $id,
        public string $reference,
        public string $agent_id,
        public string $agent,
        public ?string $incident_id,
        public ?string $incident_reference,
        public string $model,
        public array $tools,
        public string $purpose,
        public string $opened_at,
        public string $last_activity_at,
        public ?string $closed_at,
        public ?RunClosure $close_reason,
    ) {}

    public static function fromRun(AgentRun $run): self
    {
        return new self(
            $run->id,
            $run->reference,
            $run->agent_id,
            $run->agent->username,
            $run->incident_id,
            $run->incident?->reference,
            $run->model,
            $run->tools,
            $run->purpose,
            $run->opened_at->toIso8601String(),
            $run->last_activity_at->toIso8601String(),
            $run->closed_at?->toIso8601String(),
            $run->close_reason,
        );
    }
}
