<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReportData;
use App\Data\ReportSummaryData;
use App\Data\StaleReport;
use App\Http\Access\RequiresRole;
use App\Http\Requests\ApproveReportRequest;
use App\Http\Requests\GenerateReportRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\Tlp;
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
     * Generate a draft Report from the Incident's accepted Findings and Timeline. Only statements that are accepted and Supported appear, each footnoted to its Citations and Evidence hashes; Send an Export Ceiling (`ceiling`, a TLP; the Incident default when omitted): records marked above it, and Restricted Evidence, stay out and are counted in `omitted`; the banner is the highest TLP included. The content is fixed at generation. Works on a closed Incident. Send `exclude` (codes of eligible Findings, Events, Indicators and actions to leave out; anything not eligible is a 422) and `events` (`highlighted`: only Highlighted Events when any exist, the default; or `all`). The choices are stored in the Report as `selection` and the rest counted in `omitted.excluded_by_selection`; an excluded record that an included Finding cites stays in that Finding's footnotes.
     */
    #[Response(201, 'The draft Report', type: 'ReportData')]
    #[RequiresRole(Role::Analyst, human: true)]
    public function store(GenerateReportRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);

        return response()->json(ReportData::of($this->reports->generate($access->incident, $principal, $request->enum('ceiling', Tlp::class), $request->selection())), 201);
    }

    /**
     * The step before generating: every eligible item by section with what is ticked. Send the same `ceiling`, `exclude` and `events` as when generating to see their effect and any excluded record an included statement still cites; send neither and it starts from the latest Report's choices, else the defaults (Events: Highlighted when any exist).
     */
    #[Response(200, 'The eligible items', type: 'ReportSelectionPreviewData')]
    #[RequiresRole(Role::Analyst, human: true)]
    public function selection(GenerateReportRequest $request, string $code): JsonResponse
    {
        $access = $this->access($request);

        return response()->json($this->reports->preview($access->incident, $request->enum('ceiling', Tlp::class), $request->selection()));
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
    #[Response(409, 'Stale version; the body carries the current Report', type: StaleReport::class)]
    #[RequiresRole(Role::Lead, human: true)]
    public function approve(ApproveReportRequest $request, string $code, string $report): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $found = $this->reports->find($access->incident, $report);

        $approved = $this->reports->approve($found, $request->integer('version'), $principal);

        return response()->json(ReportData::of($approved));
    }
}
