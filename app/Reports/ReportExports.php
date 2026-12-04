<?php

declare(strict_types=1);

namespace App\Reports;

use App\Incidents\Incident;
use App\Jobs\GenerateReportExport;
use App\Models\Principal;
use App\Reports\Export\MarkdownRenderer;
use App\Reports\Export\PdfRenderer;
use App\Reports\Export\Renderer;
use App\Timeline\ExportStatus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Report exports (ADR 0015, 0019): the request creates a `ReportExport` row and queues the job; the job renders the
 * file from the approved Report and records its SHA-256 on the row, which the audit log keeps.
 */
final class ReportExports
{
    /** @throws NotFoundHttpException */
    public function find(IncidentReport $report, string $id): ReportExport
    {
        return ReportExport::query()->with(['report', 'author'])->where('report_id', $report->id)->whereKey($id)->first() ?? throw new NotFoundHttpException('Export not found');
    }

    /** @throws ConflictHttpException */
    public function request(Incident $incident, IncidentReport $report, ReportFormat $format, Principal $author): ReportExport
    {
        if ($report->status !== ReportStatus::Approved) {
            throw new ConflictHttpException("{$report->code} must be approved by a Lead before it is exported.");
        }
        $export = ReportExport::query()->create([
            'incident_id' => $incident->id,
            'report_id' => $report->id,
            'format' => $format,
            'status' => ExportStatus::Queued,
            'author_id' => $author->id,
        ]);
        GenerateReportExport::dispatch($export->id)->afterCommit();

        return $export->load(['report', 'author']);
    }

    /** Renders and stores the file. A finished export is left alone, and a rerun after a crash converges on the same row. */
    public function generate(string $id): void
    {
        $export = ReportExport::query()->with(['report.author', 'report.approver', 'author'])->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $author = $export->author;
        if ($export->status === ExportStatus::Queued) {
            $export = $export->change($export->version, ['status' => ExportStatus::Running], $author)->load(['report.author', 'report.approver', 'author']);
        }

        $report = $export->report;
        $content = $this->renderer($export->format)->render($report, $report->document());
        $path = "report-exports/{$export->id}.{$export->format->extension()}";
        Storage::put($path, $content);

        $export->change($export->version, [
            'status' => ExportStatus::Succeeded,
            'sha256' => hash('sha256', $content),
            'size_bytes' => strlen($content),
            'path' => $path,
            'error' => null,
            'finished_at' => Date::now(),
        ], $author);
    }

    public function fail(string $id, string $message): void
    {
        $export = ReportExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $export->change($export->version, ['status' => ExportStatus::Failed, 'error' => $message, 'finished_at' => Date::now()], $export->author);
    }

    /**
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     */
    public function content(ReportExport $export): string
    {
        if ($export->status !== ExportStatus::Succeeded || $export->path === null) {
            throw new ConflictHttpException("The export is {$export->status->value}.");
        }

        return Storage::get($export->path) ?? throw new NotFoundHttpException('The exported file is no longer available');
    }

    private function renderer(ReportFormat $format): Renderer
    {
        return match ($format) {
            ReportFormat::Markdown => new MarkdownRenderer,
            ReportFormat::Pdf => new PdfRenderer,
        };
    }
}
