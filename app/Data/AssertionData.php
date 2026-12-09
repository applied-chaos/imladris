<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Assertion as of one Revision (the current one, or the one in force at an `as_of` time). `revision.id` is what a change names
 * as `based_on` and what a link to this Assertion should name. `hypothesis` is true while no supporting link exists. `assessment`
 * is the latest Assessment of this Revision, `affected_by` the retractions and clock-skew corrections beneath it (nothing is stored; see `AssertionAffects`), `assessments` every Assessment of every Revision up to that time, oldest first.
 */
#[TypeScript]
final class AssertionData extends Data
{
    /**
     * @param  list<AssessmentData>  $assessments
     * @param  list<AssertionAffectData>  $affected_by  derived by following links: retracted or skew-corrected Observations beneath this Revision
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
        public string $created_at,
        #[DataCollectionOf(AssertionAffectData::class)]
        public array $affected_by,
    ) {}
}
