<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Assertions\Assertion;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A Reviewer's decision on one Assertion Revision. Insert-only; the latest Review of an Assertion sets its Disposition. Write
 * through `Reviews::record()`.
 *
 * @property string $id
 * @property string $assertion_id
 * @property string $assertion_revision_id
 * @property ReviewDecision $decision
 * @property string $rationale
 * @property string|null $superseded_by_id
 * @property string $reviewer_id
 * @property CarbonImmutable $recorded_at
 * @property-read Principal $reviewer
 * @property-read Assertion|null $supersededBy
 */
final class Review extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'reviews';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Reviews are immutable; record a new one.'));
        self::deleting(static fn (): never => throw new LogicException('Reviews are never deleted.'));
    }

    protected function casts(): array
    {
        return ['decision' => ReviewDecision::class, 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'reviewer_id');
    }

    /** @return BelongsTo<Assertion, $this> */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(Assertion::class, 'superseded_by_id');
    }

    /**
     * Every Review of the Assertion, newest first, across all its Revisions.
     *
     * @return Builder<self>
     */
    public static function forAssertion(Assertion $assertion): Builder
    {
        return self::query()->where('assertion_id', $assertion->id)->with(['reviewer', 'supersededBy'])->orderByDesc('recorded_at')->orderByDesc('id');
    }
}
