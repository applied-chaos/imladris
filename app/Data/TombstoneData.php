<?php

declare(strict_types=1);

namespace App\Data;

use App\Retention\IncidentTombstone;
use App\Retention\RetentionYears;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What remains of a purged Incident. */
#[TypeScript]
final class TombstoneData extends Data
{
    /**
     * @param  list<ManifestEntryData>  $manifest
     * @param  bool  $bytes_removed  false until the stored objects are gone
     */
    public function __construct(
        public string $code,
        public string $title,
        public string $opened_at,
        public string $closed_at,
        public string $purged_at,
        public string $purged_by,
        public RetentionYears $retention_years,
        public string $retention_set_by,
        public string $expires_at,
        #[DataCollectionOf(ManifestEntryData::class)]
        public array $manifest,
        public string $manifest_sha256,
        public bool $bytes_removed,
    ) {}

    public static function of(IncidentTombstone $t): self
    {
        return new self(
            $t->code,
            $t->title,
            $t->opened_at->toIso8601ZuluString(),
            $t->closed_at->toIso8601ZuluString(),
            $t->purged_at->toIso8601ZuluString(),
            $t->purger->username,
            $t->retention_years,
            $t->retentionSetter->username,
            $t->expires_at->toIso8601ZuluString(),
            array_map(static fn (array $m): ManifestEntryData => new ManifestEntryData($m['code'], $m['sha256'], $m['size_bytes'], $m['status']), $t->manifest),
            $t->manifest_sha256,
            $t->blobs_removed_at !== null,
        );
    }
}
