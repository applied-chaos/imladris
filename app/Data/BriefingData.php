<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Everything a fresh Agent needs to resume an Investigation, in one read: the Incident, the Investigation at its current Revision
 * (`investigation.revision_id` is what its next change names as `based_on`), its scope Entities with identifiers, every Open
 * Question (open first, then the rest in the order they were raised), the Agent Runs that worked on it (oldest first), the
 * Assertions it links as they stand now with their support, the coverage State Assertions it links (what it has looked at, with
 * their Disposition and review status, ADR 0045), and the Investigation's own Revision history (newest first, with the
 * reasons given). Nothing is summarised away; read the Assertions' `revision.links` for the evidence behind them.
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
     * @param  list<InvestigationRevisionData>  $history
     */
    public function __construct(
        public string $generated_at,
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
        #[DataCollectionOf(InvestigationRevisionData::class)]
        public array $history,
    ) {}
}
