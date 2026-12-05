<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something responders did or plan to do (ADR 0032). `status` is progress, `review_state` is whether the claim is
 * accepted; only a `done` action claims a fact, so only it needs Support. Evidence is cited through `Citation` (claim type course_of_action).
 *
 * @property string $incident_id
 * @property string $code
 * @property string $name
 * @property string $description
 * @property ActionStatus $status
 * @property string|null $owner_id
 * @property CarbonImmutable|null $due
 * @property CarbonImmutable|null $done_at
 * @property ReviewState $review_state
 * @property int|null $confidence
 * @property int $link_revision
 * @property-read Principal $author
 * @property-read Principal|null $owner
 */
final class CourseOfAction extends Record
{
    protected $table = 'course_of_actions';

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function auditCode(): string
    {
        return $this->code;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'status' => ActionStatus::class,
            'review_state' => ReviewState::class,
            'due' => 'immutable_date',
            'done_at' => 'immutable_datetime',
        ];
    }

    public function claimsAFact(): bool
    {
        return $this->status === ActionStatus::Done;
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'owner_id');
    }

    /** @return HasMany<CourseOfActionTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(CourseOfActionTarget::class);
    }
}
