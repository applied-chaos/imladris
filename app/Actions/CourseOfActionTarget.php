<?php

declare(strict_types=1);

namespace App\Actions;

use App\Observations\Observation;
use App\Records\Record;
use App\ReferenceData\ReferenceItem;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a Course of Action mitigates or remediates: an Observation of the Incident or a Reference Data item, exactly one of the two.
 * Part of the action and reviewed with it, not a claim of its own.
 *
 * @property string $incident_id
 * @property string $course_of_action_id
 * @property ActionRelation $relation
 * @property string|null $observation_id
 * @property string|null $reference_id
 * @property-read CourseOfAction $action
 * @property-read Observation|null $observation
 * @property-read ReferenceItem|null $reference
 */
final class CourseOfActionTarget extends Record
{
    protected $table = 'course_of_action_targets';

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'relation' => ActionRelation::class];
    }

    /** @return BelongsTo<CourseOfAction, $this> */
    public function action(): BelongsTo
    {
        return $this->belongsTo(CourseOfAction::class, 'course_of_action_id');
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'reference_id');
    }
}
