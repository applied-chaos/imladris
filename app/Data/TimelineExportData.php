<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use App\Timeline\Export\ExportOptions;
use App\Timeline\ExportFormat;
use App\Timeline\ExportStatus;
use App\Timeline\TimelineExport;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Timeline export job and, once `succeeded`, the record of the file that left the system. */
#[TypeScript]
final class TimelineExportData extends Data
{
    /**
     * @param  string|null  $sha256  of the exported file; set when the job succeeds
     * @param  string  $exported_by  who asked for it
     * @param  Tlp  $ceiling  the Export Ceiling; records marked above it, and Restricted Evidence, are left out
     * @param  int|null  $omitted_above_ceiling  how many records were left out; set when the job succeeds
     */
    public function __construct(
        public string $id,
        public ExportFormat $format,
        public ExportStatus $status,
        public ?string $sha256,
        public ?int $size_bytes,
        public ?int $event_count,
        public ?string $error,
        public string $exported_by,
        public string $requested_at,
        public ?string $finished_at,
        public int $version,
        public Tlp $ceiling,
        public ?int $omitted_above_ceiling,
    ) {}

    public static function of(TimelineExport $e): self
    {
        return new self(
            $e->id,
            $e->format,
            $e->status,
            $e->sha256,
            $e->size_bytes,
            $e->event_count,
            $e->error,
            $e->author->username,
            $e->created_at->toIso8601ZuluString(),
            $e->finished_at?->toIso8601ZuluString(),
            $e->version,
            ExportOptions::fromArray($e->options)->ceiling ?? Tlp::Clear,
            $e->omitted_above_ceiling,
        );
    }
}
