<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReportExportData;
use App\Http\Requests\ExportReportRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Reports\ReportExport;
use App\Reports\ReportExports;
use App\Reports\Reports;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class ReportExportController extends Controller
{
    public function __construct(private readonly Reports $reports, private readonly ReportExports $exports) {}

    /**
     * Past and running exports of the Report, newest first.
     *
     * @return list<ReportExportData>
     */
    #[Response(200, 'Exports', type: 'list<ReportExportData>')]
    public function index(Request $request, string $code, string $report): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $found = $this->reports->find($access->incident, $report);
        $rows = ReportExport::query()->with(['report', 'author'])->where('report_id', $found->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return array_values($rows->map(ReportExportData::of(...))->all());
    }

    /**
     * Ask for an approved Report as `markdown` or `pdf`. It runs as a job: follow `id` until `status` is `succeeded`, then download it. The finished export is recorded in the audit history with the file's SHA-256. 409 until a Lead has approved the Report.
     */
    #[Response(202, 'The export job', type: 'ReportExportData')]
    #[Response(409, 'The Report is not approved')]
    public function store(ExportReportRequest $request, string $code, string $report): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Viewer);
        $export = $this->exports->request($access->incident, $this->reports->find($access->incident, $report), $request->exportFormat(), $principal);

        return response()->json(ReportExportData::of($export), 202);
    }

    /**
     * An export job and, once `succeeded`, the SHA-256 and size of its file.
     */
    #[Response(200, 'The export', type: 'ReportExportData')]
    public function show(Request $request, string $code, string $report, string $export): ReportExportData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return ReportExportData::of($this->exports->find($this->reports->find($access->incident, $report), $export));
    }

    /**
     * The exported file, with its SHA-256 in `X-Export-SHA256`. 409 until the export has succeeded.
     */
    #[Response(200, 'The file')]
    #[Response(409, 'The export has not succeeded')]
    public function download(Request $request, string $code, string $report, string $export): HttpResponse
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Viewer);
        $item = $this->exports->find($this->reports->find($access->incident, $report), $export);
        $content = $this->exports->content($item);

        return response($content, 200, [
            'Content-Type' => $item->format->mediaType(),
            'Content-Disposition' => "attachment; filename=\"{$access->incident->code}-{$item->report->code}.{$item->format->extension()}\"",
            'X-Export-SHA256' => (string) $item->sha256,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
