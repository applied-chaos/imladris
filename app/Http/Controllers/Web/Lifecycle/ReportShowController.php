<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Lifecycle;

use App\Data\ReportData;
use App\Data\ReportExportData;
use App\Data\ReportHtmlData;
use App\Data\ReportPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Records\Tlp;
use App\Reports\ReportExport;
use App\Reports\Reports;
use App\Web\Capabilities;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReportShowController extends Controller
{
    public function __construct(private readonly Reports $reports) {}

    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $report): Response
    {
        $access = $this->access($request);
        $caps = Capabilities::of($access, $this->principal($request));
        $shown = $this->reports->find($access->incident, $report);
        $exports = ReportExport::query()->with(['report', 'author'])->where('report_id', $shown->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get()->map(ReportExportData::of(...))->all();

        return Inertia::render('Reports/Show', ['page' => new ReportPageData(
            ReportData::of($shown),
            ReportHtmlData::of($shown->document()),
            array_values($exports),
            $caps->analystPerson(),
            $caps->leadPerson(),
            $caps->person,
            $access->incident->default_tlp,
            Tlp::cases(),
        )]);
    }
}
