<?php

declare(strict_types=1);

namespace App\Data;

use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Assertion as of one Revision; `revision.id` is the `based_on` of a change and the name a link should use. `hypothesis` is true while no supporting link exists.
 * `disposition` and `review_status` are derived from the latest `review`, never stored; `independent_support` counts distinct Evidence Objects under its supporting Observations.
 */
#[TypeScript]
final class AssertionData extends Data
{
    /**
     * @param  list<AssessmentData>  $assessments
     * @param  list<AssessmentData>  $current_assessments
     * @param  list<SupportChangeData>  $support_changes
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident_id,
        public string $incident_reference,
        public string $proposed_by,
        public bool $hypothesis,
        public bool $is_current,
        public AssertionRevisionData $revision,
        public ?AssessmentData $assessment,
        #[DataCollectionOf(AssessmentData::class)]
        public array $assessments,
        #[DataCollectionOf(AssessmentData::class)]
        public array $current_assessments,
        public Disposition $disposition,
        public ReviewStatus $review_status,
        public ?ReviewData $review,
        #[DataCollectionOf(SupportChangeData::class)]
        public array $support_changes,
        public IndependentSupportData $independent_support,
        public string $created_at,
    ) {}
}
