<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Exports;

use App\Data\TimelineExportData;
use App\Data\TimelineExportPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\TimelineQueryRequest;
use App\Incidents\Role;
use App\Timeline\CitationFilter;
use App\Timeline\TimelineExport;
use Inertia\Inertia;
use Inertia\Response;

final class TimelineExportController extends Controller
{
    #[RequiresRole(Role::Viewer, human: true)]
    public function __invoke(TimelineQueryRequest $request, string $code): Response
    {
        $incident = $this->access($request)->incident;
        $rows = TimelineExport::query()->with('author')->where('incident_id', $incident->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return Inertia::render('Exports/Timeline', ['timeline' => new TimelineExportPageData(
            $incident->default_tlp,
            array_values($rows->map(TimelineExportData::of(...))->all()),
            self::filters($request),
        )]);
    }

    /** @return array<string, mixed> only what narrows the Timeline, in the shape the export API takes */
    private static function filters(TimelineQueryRequest $request): array
    {
        return array_filter(
            $request->filter()->toArray(),
            static fn (mixed $value, string $key): bool => $value !== null && $value !== [] && $value !== '' && ! ($key === 'citations' && $value === CitationFilter::All->value),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
