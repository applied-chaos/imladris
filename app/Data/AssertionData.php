<?php

declare(strict_types=1);

namespace App\Data;

use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Assertion as of one Revision (the current one, or the one in force at an `as_of` time). `revision.id` is what a change names
 * as `based_on` and what a link to this Assertion should name. `hypothesis` is true while no supporting link exists. `assessment`
 * is the latest Assessment of this Revision, `assessments` every Assessment of every Revision up to that time, oldest first.
 * `disposition` and `review_status` are derived (never stored) from `review`, the latest Review; `support_changes` lists what happened behind it
 * and `independent_support` counts the distinct Evidence Objects under its supporting Observations.
 */
#[TypeScript]
final class AssertionData extends Data
{
    /**
     * @param  list<AssessmentData>  $assessments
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
        public Disposition $disposition,
        public ReviewStatus $review_status,
        public ?ReviewData $review,
        #[DataCollectionOf(SupportChangeData::class)]
        public array $support_changes,
        public IndependentSupportData $independent_support,
        public string $created_at,
    ) {}
}
