<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ActionStatus;
use App\Actions\CourseOfActions;
use App\Actions\CourseOfActionViews;
use App\Data\CourseOfActionDetailData;
use App\Data\CourseOfActionListData;
use App\Data\StaleCourseOfAction;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Requests\CourseOfActionListRequest;
use App\Http\Requests\StoreCourseOfActionRequest;
use App\Http\Requests\UpdateCourseOfActionRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CourseOfActionController extends Controller
{
    public function __construct(private readonly CourseOfActions $actions, private readonly CourseOfActionViews $views) {}

    /**
     * An Incident's Courses of Action in code order, with counts per status. Filter with `status` and `owner` (a username), or `filter` in the shared `field:value` grammar (status, owner or `owner:none`, state, author, tag, category, highlighted; `-` negates; bare words search code and name).
     */
    #[Response(200, 'Courses of Action and counts per status', type: 'CourseOfActionListData')]
    #[RequiresRole(Role::Viewer)]
    public function index(CourseOfActionListRequest $request, string $code): CourseOfActionListData
    {
        $access = $this->access($request);

        try {
            return $this->views->list($access->incident, $request->enum('status', ActionStatus::class), $request->owner(), $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
    }

    /**
     * Record what responders did or plan to do. `targets` are `{relation: mitigates|remediates, code}` naming Observations of this Incident or Reference Data; `owner` is a member's username. Agents' actions start `proposed`; a person's `done` action is Unsupported until it cites Evidence.
     */
    #[Response(201, 'The Course of Action', type: 'CourseOfActionDetailData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreCourseOfActionRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $action = $this->actions->record($access->incident, $request->action(), $principal);

        return response()->json($this->views->detail($access->incident, $action, $principal), 201);
    }

    /**
     * A Course of Action with its targets, Citations and the Findings citing it.
     */
    #[Response(200, 'The Course of Action', type: 'CourseOfActionDetailData')]
    public function show(Request $request, string $code, string $action): CourseOfActionDetailData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->views->detail($access->incident, $this->actions->find($access->incident, $action), $principal);
    }

    /**
     * Change a Course of Action; send the `version` you read. `targets` replaces the list. Moving to `done` sets `done_at` (a past time may be sent); leaving `done` clears it. An Agent moving an action to `done` sets it back to `proposed`.
     */
    #[Response(200, 'The updated Course of Action', type: 'CourseOfActionDetailData')]
    #[Response(409, 'Stale version; the body carries the current Course of Action', type: StaleCourseOfAction::class)]
    #[RequiresRole(Role::Analyst)]
    public function update(UpdateCourseOfActionRequest $request, string $code, string $action): CourseOfActionDetailData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->actions->find($access->incident, $action);

        $changed = $this->actions->edit($item, $request->integer('version'), $request->columns(), $request->targets(), $principal);

        return $this->views->detail($access->incident, $changed, $principal);
    }

    /**
     * Remove a Course of Action recorded in error; it, its targets and Citations stay in the history. Send `?version=`. Refused while a Finding cites it.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version (body carries the current Course of Action) or cited by a Finding', type: StaleCourseOfAction::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $action): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->actions->find($access->incident, $action);

        $this->actions->delete($item, $request->integer('version'), $principal);

        return response()->noContent();
    }
}
