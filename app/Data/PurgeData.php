<?php

declare(strict_types=1);

namespace App\Data;

use App\Purges\Purge;
use App\Purges\PurgeSubject;
use App\Purges\Tombstone;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Administrator's Purge (ADR 0048), run as a queued job: `complete` is false until it finishes, `last_error` says why the last run stopped, and asking again resumes it.
 * `purged_records` counts tombstones left so far.
 */
#[TypeScript]
final class PurgeData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public PurgeSubject $subject,
        public string $subject_reference,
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
            $purge->reference,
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
