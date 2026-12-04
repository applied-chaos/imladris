<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Lifecycle;

use App\Data\StatusChangeData;
use App\Data\StatusPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use App\Retention\RetentionPeriods;
use App\Retention\RetentionYears;
use App\Timeline\Event;
use App\Timeline\EventKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StatusController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, RetentionPeriods $periods): Response
    {
        $access = $this->access($request);
        $events = Event::query()->with('author')->where('incident_id', $access->incident->id)->where('kind', EventKind::IncidentStatus)
            ->orderByDesc('starts_at')->orderByDesc('code')->get();
        $canChange = $access->role === Role::Lead && $this->principal($request)->kind === PrincipalKind::Human;

        return Inertia::render('Lifecycle/Status', ['status' => new StatusPageData(
            array_values($events->map(StatusChangeData::fromEvent(...))->all()),
            $canChange,
            $periods->defaultYears()->value,
            RetentionYears::offered(),
        )]);
    }
}
