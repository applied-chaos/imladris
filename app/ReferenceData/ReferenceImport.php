<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;

/**
 * One STIX bundle upload and its background load (ADR 0011, 0015). The row is the job reference and, once
 * succeeded, the sync record the list endpoint reports.
 *
 * @property string $source
 * @property string|null $path
 * @property ImportStatus $status
 * @property array<string, int>|null $counts
 * @property int $skipped
 * @property string|null $error
 * @property CarbonImmutable|null $finished_at
 */
final class ReferenceImport extends Record
{
    /** A queued import of the bundle already stored at `$path`; the caller runs or dispatches the job. */
    public static function queue(string $id, string $source, string $path, Principal $author): self
    {
        return self::query()->forceCreate([
            'id' => $id,
            'source' => mb_substr($source, 0, 255),
            'path' => $path,
            'status' => ImportStatus::Queued,
            'author_id' => $author->id,
        ]);
    }

    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'status' => ImportStatus::class,
            'counts' => 'array',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
