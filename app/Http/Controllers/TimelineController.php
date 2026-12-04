<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\TimelineData;
use App\Http\Requests\TimelineQueryRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Timeline\Timeline;
use Dedoc\Scramble\Attributes\Response;

final class TimelineController extends Controller
{
    public function __construct(private readonly Timeline $timeline) {}

    /**
     * The Incident's Events in Clock Skew-applied time order, narrowed by the filters. Read-only: the Timeline has no write routes.
     */
    #[Response(200, 'The Timeline', type: 'TimelineData')]
    public function show(TimelineQueryRequest $request, string $code): TimelineData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return $this->timeline->build($access->incident, $request->filter(), $request->columns());
    }
}
