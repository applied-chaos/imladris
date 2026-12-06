<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Lifecycle;

use App\Data\ReportListPageData;
use App\Data\ReportSummaryData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Records\Tlp;
use App\Reports\IncidentReport;
use App\Reports\ReportStatus;
use App\Web\Capabilities;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReportListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $access = $this->access($request);
        $caps = Capabilities::of($access, $this->principal($request));
        $status = ReportStatus::tryFrom($request->string('status')->toString());

        $all = IncidentReport::query()->with(['author', 'approver'])->where('incident_id', $access->incident->id)->orderByDesc('code')->get();
        $counts = [];
        foreach ($all as $row) {
            $counts[$row->status->value] = ($counts[$row->status->value] ?? 0) + 1;
        }
        $shown = $status === null ? $all : $all->filter(static fn (IncidentReport $r): bool => $r->status === $status);

        return Inertia::render('Reports/Index', ['list' => new ReportListPageData(
            array_values($shown->map(static fn (IncidentReport $r): ReportSummaryData => ReportSummaryData::of($r, $r->document()))->all()),
            $status->value ?? 'all',
            $counts,
            $caps->analystPerson(),
            $access->incident->default_tlp,
            Tlp::cases(),
        )]);
    }
}
