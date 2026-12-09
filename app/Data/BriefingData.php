<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Everything a fresh Agent needs to resume an Investigation in one read: Incident, Investigation (`investigation.revision_id` is the next `based_on`), scope Entities, Open Questions, Agent Runs, linked Assertions with support, coverage State Assertions, what stands behind each of those Assertions (`support`), those still waiting for a Reviewer (`pending_review`), the Actions taken on the scope Entities (newest first), the timeline inside the Investigation's window (`timeline`) and Revision history. With `as_of` it is all as it stood then.
 * Nothing is summarised away; read the Assertions' `revision.links` for the evidence.
 */
#[TypeScript]
final class BriefingData extends Data
{
    /**
     * @param  list<EntityData>  $entities
     * @param  list<OpenQuestionData>  $open_questions
     * @param  list<AgentRunData>  $runs
     * @param  list<AssertionData>  $assertions
     * @param  list<AssertionData>  $coverage
     * @param  list<ActionData>  $actions
     * @param  list<BriefingSupportData>  $support
     * @param  list<BriefingPendingReviewData>  $pending_review
     * @param  list<InvestigationRevisionData>  $history
     */
    public function __construct(
        public string $generated_at,
        public ?string $as_of,
        public BriefingIncidentData $incident,
        public InvestigationData $investigation,
        #[DataCollectionOf(EntityData::class)]
        public array $entities,
        #[DataCollectionOf(OpenQuestionData::class)]
        public array $open_questions,
        #[DataCollectionOf(AgentRunData::class)]
        public array $runs,
        #[DataCollectionOf(AssertionData::class)]
        public array $assertions,
        #[DataCollectionOf(AssertionData::class)]
        public array $coverage,
        #[DataCollectionOf(BriefingSupportData::class)]
        public array $support,
        #[DataCollectionOf(BriefingPendingReviewData::class)]
        public array $pending_review,
        #[DataCollectionOf(ActionData::class)]
        public array $actions,
        public BriefingTimelineData $timeline,
        #[DataCollectionOf(InvestigationRevisionData::class)]
        public array $history,
    ) {}
}
