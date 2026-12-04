<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Exports;

use App\Bundles\BundleExport;
use App\Data\BundleExportData;
use App\Data\ExportsPageData;
use App\Data\ReportExportData;
use App\Data\StixExportData;
use App\Data\TimelineExportData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Records\Markings;
use App\Reports\ReportExport;
use App\Stix\StixExport;
use App\Timeline\TimelineExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ExportsController extends Controller
{
    #[RequiresRole(Role::Viewer, human: true)]
    public function __invoke(Request $request, string $code): Response
    {
        $principal = $this->principal($request);
        $incident = $this->access($request)->incident;
        $lead = Markings::mayLoosen($incident, $principal);
        $stix = StixExport::query()->with('author')->where('incident_id', $incident->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $bundles = $lead ? array_values(BundleExport::query()->with('author')->where('incident_id', $incident->id)->orderByDesc('created_at')->orderByDesc('id')->get()->map(BundleExportData::of(...))->all()) : [];
        $timeline = TimelineExport::query()->with('author')->where('incident_id', $incident->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $reports = ReportExport::query()->with(['author', 'report'])->where('incident_id', $incident->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return Inertia::render('Exports/Index', ['exports' => new ExportsPageData(
            $incident->default_tlp,
            array_values($stix->map(StixExportData::of(...))->all()),
            $bundles,
            array_values($timeline->map(TimelineExportData::of(...))->all()),
            array_values($reports->map(ReportExportData::of(...))->all()),
            $lead,
            $lead,
            $incident->status === IncidentStatus::Closed,
        )]);
    }
}
