<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionPurpose;
use App\Actions\ActionStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Action as of one Revision: the current one, or the one in force at an `as_of` time. `revision_id` is what a change names
 * as `based_on`. `next_statuses` are the statuses it may move to. `occurred_*` is the interval staff gave (null is unknown, never
 * filled in); `supporting` are the Observations that show the result, their own times already corrected for clock skew.
 * `verification_unsupported` is true when the Action is verified but every supporting Observation has since been retracted or purged.
 */
#[TypeScript]
final class ActionData extends Data
{
    /**
     * @param  list<ActionStatus>  $next_statuses
     * @param  list<ActionTargetData>  $targets
     * @param  list<ObservationData>  $supporting
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident_id,
        public string $incident_reference,
        public string $summary,
        public string $actor,
        public ActionPurpose $purpose,
        public ActionStatus $status,
        public array $next_statuses,
        public ?string $outcome,
        public ?string $occurred_earliest,
        public ?string $occurred_latest,
        public ?string $source_timestamp,
        #[DataCollectionOf(ActionTargetData::class)]
        public array $targets,
        #[DataCollectionOf(ObservationData::class)]
        public array $supporting,
        public bool $verification_unsupported,
        public string $revision_id,
        public int $revision_number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $agent_run_id,
        public ?string $reason,
        public string $created_at,
    ) {}
}
