<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReportData;
use App\Data\ReportSummaryData;
use App\Data\StaleReport;
use App\Http\Requests\ApproveReportRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\StaleRecord;
use App\Reports\IncidentReport;
use App\Reports\Reports;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportController extends Controller
{
    public function __construct(private readonly Reports $reports) {}

    /**
     * The Incident's Reports, newest first, without their content.
     *
     * @return list<ReportSummaryData>
     */
    #[Response(200, 'Reports', type: 'list<ReportSummaryData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $rows = IncidentReport::query()->with(['author', 'approver'])->where('incident_id', $access->incident->id)->orderByDesc('code')->get();

        return array_values($rows->map(static fn (IncidentReport $r): ReportSummaryData => ReportSummaryData::of($r, $r->document()))->all());
    }

    /**
     * Generate a draft Report from the Incident's accepted Findings and Timeline. Only statements that are accepted and Supported appear, each footnoted to its Citations and Evidence hashes; Restricted Evidence shows its code and hash only. The content is fixed at generation. Works on a closed Incident.
     */
    #[Response(201, 'The draft Report', type: 'ReportData')]
    public function store(Request $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Analyst);

        return response()->json(ReportData::of($this->reports->generate($access->incident, $principal)), 201);
    }

    #[Response(200, 'The Report', type: 'ReportData')]
    public function show(Request $request, string $code, string $report): ReportData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return ReportData::of($this->reports->find($access->incident, $report));
    }

    /**
     * Approve the Report (Lead, a person). Approving an approved Report changes nothing. Only an approved Report can be exported.
     */
    #[Response(200, 'The approved Report', type: 'ReportData')]
    #[Response(409, 'Stale version; the body carries the current Report', type: 'StaleReport')]
    public function approve(ApproveReportRequest $request, string $code, string $report): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Lead);
        $found = $this->reports->find($access->incident, $report);

        try {
            $approved = $this->reports->approve($found, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            $current = $stale->current;
            assert($current instanceof IncidentReport);

            return response()->json(new StaleReport($stale->getMessage(), ReportData::of($current->load(['author', 'approver']))), 409);
        }

        return response()->json(ReportData::of($approved));
    }
}
