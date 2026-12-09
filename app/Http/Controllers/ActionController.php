<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Action;
use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionPurpose;
use App\Actions\ActionRevision;
use App\Actions\Actions;
use App\Actions\ActionStatus;
use App\Actions\ActionVisibility;
use App\Data\ActionData;
use App\Data\ActionPage;
use App\Data\ActionRevisionPage;
use App\Entities\Entity;
use App\Http\Access\RequiresCapability;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\RequestInput;
use App\Http\Requests\RecordActionRequest;
use App\Http\Requests\ReviseActionRequest;
use App\Incidents\Capability;
use App\Observations\ObservationVisibility;
use App\Revisions\RevisionContext;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Actions staff or Agents took or planned in an Incident (PRD FR-10). Attacker activity is never an Action. Every change is
 * a new immutable Revision (ADR 0041).
 */
final class ActionController extends Controller
{
    public function __construct(private readonly Actions $actions) {}

    /**
     * The Incident's Actions, by reference. `status`, `purpose` and `entity` (ENT-1, counting Entities merged into it) filter.
     */
    #[Response(200, 'A page of Actions', type: 'ActionPage')]
    #[Response(403, 'Needs action.read on the Incident')]
    #[RequiresCapability(Capability::ActionRead)]
    public function index(Request $request, string $incident): ActionPage
    {
        $request->validate([
            'status' => ['sometimes', Rule::enum(ActionStatus::class)],
            'purpose' => ['sometimes', Rule::enum(ActionPurpose::class)],
            'entity' => ['sometimes', 'string'],
        ]);
        $entity = $request->filled('entity') ? Entity::findByIdOrReference($request->string('entity')->toString()) : null;
        if ($request->filled('entity') && $entity === null) {
            return new ActionPage([], null);
        }

        $presenter = ActionPresenter::for($this->principal($request));
        $page = CursorPage::of(
            ActionListing::query(
                ActionVisibility::of($this->principal($request)),
                $this->incident($request),
                $entity,
                $request->filled('status') ? ActionStatus::from($request->string('status')->toString()) : null,
                $request->filled('purpose') ? ActionPurpose::from($request->string('purpose')->toString()) : null,
            ),
            $request,
            static fn (Action $action): Action => $action,
        );

        return new ActionPage($presenter->current($page['data']), $page['next_cursor']);
    }

    /**
     * Actions taken on the Entity (and any merged into it) across every Incident the caller can read, by reference.
     */
    #[Response(200, 'A page of Actions', type: 'ActionPage')]
    #[Response(403, 'Needs entity.read on some Incident')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function forEntity(Request $request, Entity $entity): ActionPage
    {
        $presenter = ActionPresenter::for($this->principal($request));
        $page = CursorPage::of(
            ActionListing::query(ActionVisibility::of($this->principal($request)), entity: $entity),
            $request,
            static fn (Action $action): Action => $action,
        );

        return new ActionPage($presenter->current($page['data']), $page['next_cursor']);
    }

    /**
     * One Action by UUID or reference (`ACT-1`). With `as_of` (an instant) it is the Action as recorded then, 404 if not yet recorded.
     */
    #[Response(200, 'The Action', type: 'ActionData')]
    #[Response(403, 'Needs action.read on the Incident')]
    #[Response(404, 'No such Action in the Incident, or it was not recorded yet at as_of')]
    #[RequiresCapability(Capability::ActionRead)]
    public function show(Request $request, string $incident, string $action): ActionData
    {
        $request->validate(['as_of' => ['sometimes', 'date']]);
        $found = $this->find($request, $action);
        $presenter = ActionPresenter::for($this->principal($request));
        if (! $request->filled('as_of')) {
            return $presenter->current([$found])[0];
        }

        $revision = $found->revisionAsOf(RequestInput::asOf($request) ?? CarbonImmutable::now('UTC'));
        if (! $revision instanceof ActionRevision) {
            throw new ApiException(404, 'action.not_yet_recorded', 'This Action had not been recorded at that time.');
        }

        return $presenter->at($found, $revision->load('author'));
    }

    /**
     * Every Revision of the Action, newest first: what it said, who recorded it, in which Agent Run and why.
     */
    #[Response(200, 'A page of Revisions', type: 'ActionRevisionPage')]
    #[Response(403, 'Needs action.read on the Incident')]
    #[RequiresCapability(Capability::ActionRead)]
    public function revisions(Request $request, string $incident, string $action): ActionRevisionPage
    {
        $found = $this->find($request, $action);
        $presenter = ActionPresenter::for($this->principal($request));
        $page = CursorPage::of(ActionRevision::query()->where('record_id', $found->id)->with('author')->orderByDesc('number'), $request, static fn (ActionRevision $r): ActionRevision => $r);

        return new ActionRevisionPage($presenter->revisions($page['data']), $page['next_cursor']);
    }

    /**
     * Record an Action: `{summary, actor, purpose, status, targets, outcome?, occurred?, supporting_observations?, reason?}`.
     * `actor` is who did or will do it (a person, team, tool or Agent, as text). `targets` are Entities (`ENT-1`), at least one.
     * `occurred` is `{earliest?, latest?, source_timestamp?}`: an interval, with the original text. `status` may start at any
     * value, but `verified` needs at least one supporting Observation (`OBS-3`) of this Incident that shows the result.
     */
    #[Response(201, 'The Action, at Revision 1', type: 'ActionData')]
    #[Response(403, 'Needs action.record on the Incident')]
    #[Response(422, 'Invalid, an unknown target or Observation, or verified without support')]
    #[RequiresCapability(Capability::ActionRecord)]
    public function store(RecordActionRequest $request, string $incident): JsonResponse
    {
        $principal = $this->principal($request);
        $action = $this->actions->record($this->incident($request), $request->content(), ObservationVisibility::of($principal), RevisionContext::forRequest($request, $request->reason()));

        return response()->json(ActionPresenter::for($principal)->current([$action->load('incident')])[0], 201);
    }

    /**
     * Record a new Revision of the Action: send its whole new content, the Revision you read as `based_on`, and a reason.
     * The status may only move along `next_statuses` (422 `action.invalid_transition`); 409 `version.stale` (with the current
     * Action) when it has moved on.
     */
    #[Response(200, 'The Action at its new Revision', type: 'ActionData')]
    #[Response(403, 'Needs action.record on the Incident')]
    #[Response(409, 'Stale based_on', type: 'StaleAction')]
    #[Response(422, 'Invalid, a status that cannot follow, or verified without support')]
    #[RequiresCapability(Capability::ActionRecord)]
    public function update(ReviseActionRequest $request, string $incident, string $action): ActionData
    {
        $principal = $this->principal($request);
        $revised = $this->actions->revise($this->find($request, $action), $request->content(), $request->basedOn(), ObservationVisibility::of($principal), RevisionContext::forRequest($request, $request->reason()));

        return ActionPresenter::for($principal)->current([$revised->load('incident')])[0];
    }

    private function find(Request $request, string $action): Action
    {
        return Action::query()->with('incident')->where('incident_id', $this->incident($request)->id)->whereIdOrReference($action)->firstOr(static fn () => abort(404));
    }
}
