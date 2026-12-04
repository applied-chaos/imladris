<?php

declare(strict_types=1);

namespace App\Data;

use App\Bundles\BundleExport;
use App\Timeline\ExportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A full Import Bundle export job and, once `succeeded`, the record of the file that left the system. */
#[TypeScript]
final class BundleExportData extends Data
{
    /**
     * @param  string|null  $sha256  of the exported file; set when the job succeeds
     * @param  string  $exported_by  who asked for it
     */
    public function __construct(
        public string $id,
        public ExportStatus $status,
        public ?string $sha256,
        public ?int $size_bytes,
        public ?int $record_count,
        public ?int $withheld_evidence,
        public ?int $withheld_citations,
        public ?string $error,
        public string $exported_by,
        public string $requested_at,
        public ?string $finished_at,
        public int $version,
    ) {}

    public static function of(BundleExport $e): self
    {
        return new self(
            $e->id,
            $e->status,
            $e->sha256,
            $e->size_bytes,
            $e->record_count,
            $e->withheld_evidence,
            $e->withheld_citations,
            $e->error,
            $e->author->username,
            $e->created_at?->toIso8601ZuluString() ?? '',
            $e->finished_at?->toIso8601ZuluString(),
            $e->version,
        );
    }
}
