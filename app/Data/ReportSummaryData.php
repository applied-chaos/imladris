<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use App\Reports\IncidentReport;
use App\Reports\ReportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Report without its content. */
#[TypeScript]
final class ReportSummaryData extends Data
{
    public function __construct(
        public string $code,
        public ReportStatus $status,
        public Tlp $banner,
        public int $finding_count,
        public int $event_count,
        public string $generated_by,
        public string $generated_at,
        public ?string $approved_by,
        public ?string $approved_at,
        public int $version,
    ) {}

    public static function of(IncidentReport $report, ReportContentData $content): self
    {
        return new self(
            $report->code,
            $report->status,
            $content->banner,
            count($content->findings),
            count($content->timeline),
            $report->author->username,
            $report->created_at?->toIso8601ZuluString() ?? '',
            $report->approver?->username,
            $report->approved_at?->toIso8601ZuluString(),
            $report->version,
        );
    }
}
