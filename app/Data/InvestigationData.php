<?php

declare(strict_types=1);

namespace App\Data;

use App\Investigations\InvestigationStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Investigation at its current Revision; `revision_id` is the `based_on` of a change and `next_statuses` the statuses it may move to. A null window end is unbounded.
 * The counts are open Open Questions and linked Agent Runs and Assertions; the Briefing has the rows.
 */
#[TypeScript]
final class InvestigationData extends Data
{
    /**
     * @param  list<InvestigationStatus>  $next_statuses
     * @param  list<InvestigationEntityData>  $entities
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident_id,
        public string $incident_reference,
        public string $question,
        public InvestigationStatus $status,
        public array $next_statuses,
        #[DataCollectionOf(InvestigationEntityData::class)]
        public array $entities,
        public ?string $window_from,
        public ?string $window_until,
        public ?string $conclusion,
        public int $open_question_count,
        public int $run_count,
        public int $assertion_count,
        public string $revision_id,
        public int $revision_number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $agent_run_id,
        public ?string $reason,
        public string $created_at,
    ) {}
}
