<?php

declare(strict_types=1);

namespace App\Purges;

use App\Models\Principal;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An Administrator's request to Purge one record, kept for good. Only `completed_at` and `last_error` ever change; a run that
 * stops part way leaves `completed_at` null and the next run finishes the job.
 *
 * @property string $id
 * @property PurgeSubject $subject_type
 * @property string $subject_id
 * @property string $subject_reference
 * @property string $incident_reference
 * @property string $reason
 * @property string $requested_by
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $last_error
 * @property-read Principal $requester
 */
final class Purge extends Model
{
    use HasDisplayReference;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purges';

    protected $guarded = [];

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Purge;
    }

    /** @return BelongsTo<Principal, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'requested_by');
    }

    protected function casts(): array
    {
        return ['subject_type' => PurgeSubject::class, 'requested_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    /** @return Builder<self> */
    public static function newestFirst(): Builder
    {
        return self::query()->with('requester')->orderByDesc('requested_at')->orderByDesc('id');
    }

    /** The Purge by id; 404 otherwise. */
    public static function named(string $id): self
    {
        return self::query()->whereIdOrReference($id)->first() ?? throw new NotFoundHttpException;
    }
}
