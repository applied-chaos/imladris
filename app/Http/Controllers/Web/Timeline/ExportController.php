<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Timeline;

use App\Data\TimelineExportPageData;
use App\Data\TimelineFilterData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Http\Controllers\TimelineExportController;
use App\Http\Requests\TimelineQueryRequest;
use App\Incidents\Role;
use App\Timeline\Timeline;
use App\Timeline\TimelineExport;
use Inertia\Inertia;
use Inertia\Response;

final class ExportController extends Controller
{
    public function __construct(private readonly Timeline $timeline) {}

    #[RequiresRole(Role::Viewer)]
    public function __invoke(TimelineQueryRequest $request, string $code): Response
    {
        $incident = $this->access($request)->incident;
        $filter = $request->filter();
        $rows = TimelineExport::query()->with('author')->where('incident_id', $incident->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get();
        $matching = $this->timeline->matching($incident, $filter);

        return Inertia::render('Timeline/Export', ['page' => new TimelineExportPageData(
            TimelineFilterData::fromFilter($filter),
            $matching['total'],
            count($matching['events']),
            $incident->default_tlp,
            $request->columns(),
            array_values($rows->map(TimelineExportController::view(...))->all()),
        )]);
    }
}
