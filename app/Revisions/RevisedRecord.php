<?php

declare(strict_types=1);

namespace App\Revisions;

use App\References\HasDisplayReference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The head row of a revisable record (ADR 0041): identity, display reference and a pointer to the current Revision. The
 * content lives in the Revision table, so subclasses name it. Create with `Revisions::create`, change with `Revisions::append`;
 * never save a head by hand.
 *
 * Another record links to a Revision id, not to the head, so a link keeps meaning what it meant when it was made.
 *
 * @template TRevision of Revision
 *
 * @property string $id
 * @property string|null $current_revision_id
 * @property CarbonImmutable $created_at
 * @property-read TRevision|null $current
 */
abstract class RevisedRecord extends Model
{
    use HasDisplayReference, HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return class-string<TRevision> */
    abstract public static function revisionClass(): string;

    /** Runs inside the write's transaction after each Revision is inserted and the head points at it: keep derived rows here. */
    /** @param TRevision $revision */
    public function revisionAppended(Revision $revision): void {}

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TRevision, $this> */
    public function current(): BelongsTo
    {
        return $this->belongsTo(static::revisionClass(), 'current_revision_id');
    }

    /** @return HasMany<TRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(static::revisionClass(), 'record_id')->orderBy('number');
    }

    /**
     * The Revision in force at `$at`, or null when the record had not been recorded yet.
     *
     * @return TRevision|null
     */
    public function revisionAsOf(\DateTimeInterface $at): ?Revision
    {
        return static::revisionClass()::query()->where('record_id', $this->id)->asOf($at)->first();
    }
}
