<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Lifecycle;

use App\Actions\ActionStatus;
use App\Actions\CourseOfActionViews;
use App\Data\CourseOfActionData;
use App\Data\StatusChangeData;
use App\Data\StatusPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Retention\RetentionPeriods;
use App\Retention\RetentionYears;
use App\Timeline\Event;
use App\Timeline\EventKind;
use App\Web\Capabilities;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StatusController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, RetentionPeriods $periods, CourseOfActionViews $actions): Response
    {
        $access = $this->access($request);
        $events = Event::query()->with('author')->where('incident_id', $access->incident->id)->where('kind', EventKind::IncidentStatus)
            ->orderByDesc('starts_at')->orderByDesc('code')->get();
        $canChange = Capabilities::of($access, $this->principal($request))->leadPerson();

        return Inertia::render('Lifecycle/Status', ['status' => new StatusPageData(
            array_values($events->map(StatusChangeData::fromEvent(...))->all()),
            $canChange,
            $periods->defaultYears()->value,
            RetentionYears::offered(),
            array_values(array_filter(
                $actions->list($access->incident, null, null)->items,
                static fn (CourseOfActionData $a): bool => $a->status === ActionStatus::Planned || $a->status === ActionStatus::InProgress,
            )),
        )]);
    }
}
