<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionPurpose;
use App\Actions\ActionStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Revision of an Action: the full content at that point (targets and Observations by reference), who recorded it, in which Agent Run, and why. */
#[TypeScript]
final class ActionRevisionData extends Data
{
    /**
     * @param  list<string>  $targets
     * @param  list<string>  $supporting
     */
    public function __construct(
        public string $id,
        public int $number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $agent_run_id,
        public ?string $reason,
        public string $summary,
        public string $actor,
        public ActionPurpose $purpose,
        public ActionStatus $status,
        public ?string $outcome,
        public ?string $occurred_earliest,
        public ?string $occurred_latest,
        public ?string $source_timestamp,
        public array $targets,
        public array $supporting,
    ) {}
}
