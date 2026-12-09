<?php

declare(strict_types=1);

namespace App\Data;

use App\Purges\Purge;
use App\Purges\PurgeSubject;
use App\Purges\Tombstone;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Administrator's Purge of one record (ADR 0048). It runs as a queued job: `complete` is false (and `completed_at` null)
 * until the job has finished, and `last_error` says why the last run stopped; asking again resumes it. `purged_records` counts
 * the tombstones it has left so far (the record itself and, for an Incident or an Evidence Item, what went with it).
 */
#[TypeScript]
final class PurgeData extends Data
{
    public function __construct(
        public string $id,
        public PurgeSubject $subject,
        public string $reference,
        public string $incident_reference,
        public string $reason,
        public string $requested_by,
        public string $requested_at,
        public bool $complete,
        public ?string $completed_at,
        public ?string $last_error,
        public int $purged_records,
    ) {}

    public static function fromPurge(Purge $purge): self
    {
        $purge->loadMissing('requester');

        return new self(
            $purge->id,
            $purge->subject_type,
            $purge->subject_reference,
            $purge->incident_reference,
            $purge->reason,
            $purge->requester->username,
            $purge->requested_at->toIso8601String(),
            $purge->completed_at !== null,
            $purge->completed_at?->toIso8601String(),
            $purge->last_error,
            Tombstone::query()->where('purge_id', $purge->id)->count(),
        );
    }
}
