<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use App\Reports\ReportExport;
use App\Reports\ReportFormat;
use App\Timeline\ExportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Report export job and, once `succeeded`, the record of the file that left the system. */
#[TypeScript]
final class ReportExportData extends Data
{
    /**
     * @param  string|null  $sha256  of the exported file; set when the job succeeds
     * @param  string  $exported_by  who asked for it
     * @param  Tlp  $ceiling  the Export Ceiling the Report was generated under
     * @param  int  $omitted_above_ceiling  statements the Report leaves out for being above it
     * @param  int  $citations_withheld  cited records withheld (above the ceiling or Restricted)
     */
    public function __construct(
        public string $id,
        public string $report,
        public ReportFormat $format,
        public ExportStatus $status,
        public ?string $sha256,
        public ?int $size_bytes,
        public ?string $error,
        public string $exported_by,
        public string $requested_at,
        public ?string $finished_at,
        public int $version,
        public Tlp $ceiling,
        public int $omitted_above_ceiling,
        public int $citations_withheld,
    ) {}

    public static function of(ReportExport $e): self
    {
        $document = $e->report->document();

        return new self(
            $e->id,
            $e->report->code,
            $e->format,
            $e->status,
            $e->sha256,
            $e->size_bytes,
            $e->error,
            $e->author->username,
            $e->created_at->toIso8601ZuluString(),
            $e->finished_at?->toIso8601ZuluString(),
            $e->version,
            $document->ceiling,
            $document->omitted->above_ceiling,
            $document->omitted->citations_withheld,
        );
    }
}
