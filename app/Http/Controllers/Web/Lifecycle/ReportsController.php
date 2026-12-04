<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Lifecycle;

use App\Data\ReportData;
use App\Data\ReportExportData;
use App\Data\ReportsPageData;
use App\Data\ReportSummaryData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use App\Records\Tlp;
use App\Reports\IncidentReport;
use App\Reports\Reports;
use App\Reports\ReportExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Report screen: `/reports` shows the newest Report, `/reports/{RP-001}` a chosen one. */
final class ReportsController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, Reports $reports, ?string $report = null): Response
    {
        $access = $this->access($request);
        $person = $this->principal($request)->kind === PrincipalKind::Human;
        $rows = IncidentReport::query()->with(['author', 'approver'])->where('incident_id', $access->incident->id)->orderByDesc('code')->get();
        $shown = $report === null ? $rows->first() : $reports->find($access->incident, $report);
        $exports = $shown === null ? [] : ReportExport::query()->with(['report', 'author'])->where('report_id', $shown->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get()->map(ReportExportData::of(...))->all();
        $ceilings = Tlp::cases();
        usort($ceilings, static fn (Tlp $a, Tlp $b): int => $a->rank() <=> $b->rank());

        return Inertia::render('Lifecycle/Report', ['reports' => new ReportsPageData(
            array_values($rows->map(static fn (IncidentReport $r): ReportSummaryData => ReportSummaryData::of($r, $r->document()))->all()),
            $shown === null ? null : ReportData::of($shown),
            array_values($exports),
            $person && $access->role->atLeast(Role::Analyst),
            $person && $access->role === Role::Lead,
            $person,
            $access->incident->default_tlp,
            $ceilings,
        )]);
    }
}
