<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Timeline;

use App\Data\SavedFilterData;
use App\Data\TimelineFilterData;
use App\Data\TimelinePageData;
use App\Filters\FilterList;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\TimelineQueryRequest;
use App\Incidents\Role;
use App\Timeline\SavedFilters;
use App\Timeline\Timeline;
use App\Web\Capabilities;
use App\Web\TimelinePages;
use Inertia\Inertia;
use Inertia\Response;

final class TimelineController extends Controller
{
    public function __construct(private readonly Timeline $timeline, private readonly SavedFilters $saved, private readonly TimelinePages $pages) {}

    #[RequiresRole(Role::Viewer)]
    public function __invoke(TimelineQueryRequest $request, string $code): Response
    {
        $access = $this->access($request);
        $filter = $request->filter();
        $principal = $this->principal($request);

        return Inertia::render('Timeline/Index', ['page' => new TimelinePageData(
            $this->timeline->build($access->incident, $filter, $request->columns()),
            TimelineFilterData::fromFilter($filter),
            array_map(fn ($row): SavedFilterData => $this->saved->view($row), $this->saved->all($access->incident, FilterList::Timeline)),
            Capabilities::of($access, $principal)->write(),
            $this->pages->openEvent($access, $principal, $request->openEvent()),
        )]);
    }
}
