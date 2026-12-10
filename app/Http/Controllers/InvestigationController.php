<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\BriefingData;
use App\Data\InvestigationData;
use App\Data\InvestigationLinkData;
use App\Data\InvestigationPage;
use App\Data\InvestigationRevisionPage;
use App\Data\OpenQuestionData;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\Requests\AsOfRequest;
use App\Http\Requests\InvestigationListRequest;
use App\Http\Requests\LinkInvestigationRequest;
use App\Http\Requests\OpenInvestigationRequest;
use App\Http\Requests\RaiseQuestionRequest;
use App\Http\Requests\ReviseInvestigationRequest;
use App\Http\Requests\SettleQuestionRequest;
use App\Incidents\Capability;
use App\Investigations\BriefingBuilder;
use App\Investigations\Investigation;
use App\Investigations\InvestigationPresenter;
use App\Investigations\InvestigationRevision;
use App\Investigations\Investigations;
use App\Investigations\OpenQuestion;
use App\Revisions\RevisionContext;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

/** Investigations (PRD FR-19): a scoped question in an Incident. Each change is a new immutable Revision (ADR 0041); Open Questions are versioned records. */
final class InvestigationController extends Controller
{
    public function __construct(private readonly Investigations $investigations) {}

    /**
     * The Incident's Investigations, by reference. `status` filters.
     */
    #[Response(200, 'A page of Investigations', type: 'InvestigationPage')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function index(InvestigationListRequest $request, string $incident): InvestigationPage
    {
        $page = CursorPage::of(Investigation::listing($this->incident($request), $request->status()), $request, static fn (Investigation $investigation): Investigation => $investigation);

        return new InvestigationPage(InvestigationPresenter::for($this->principal($request))->current($page['data']), $page['next_cursor']);
    }

    /**
     * One Investigation by UUID or reference (`INV-1`). With `as_of` (an instant) it is the Revision in force then, with the Open Question and link counts of that time.
     */
    #[Response(200, 'The Investigation', type: 'InvestigationData')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[Response(404, 'No such Investigation in the Incident, or it was not recorded yet at as_of')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function show(AsOfRequest $request, string $incident, string $investigation): InvestigationData
    {
        $at = $request->asOf();

        return InvestigationPresenter::for($this->principal($request))->current([$this->recordedBy($this->find($request, $investigation), $at)], $at)[0];
    }

    /** Everything a fresh Agent needs to resume, in one read: Incident, Investigation, scope Entities, Open Questions, Agent Runs, linked Assertions with what supports them and what still needs a Reviewer, Actions, the window's timeline, and Revision history. Start here. With `as_of` (an instant) it is all as it stood then. */
    #[Response(200, 'The Briefing', type: 'BriefingData')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[Response(404, 'No such Investigation in the Incident, or it was not recorded yet at as_of')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function briefing(AsOfRequest $request, string $incident, string $investigation): BriefingData
    {
        $at = $request->asOf();

        return BriefingBuilder::for($this->principal($request))->build($this->recordedBy($this->find($request, $investigation), $at), $at);
    }

    /**
     * Every Revision of the Investigation, newest first: what it said, who recorded it, in which Agent Run and why.
     */
    #[Response(200, 'A page of Revisions', type: 'InvestigationRevisionPage')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function revisions(Request $request, string $incident, string $investigation): InvestigationRevisionPage
    {
        $found = $this->find($request, $investigation);
        $page = CursorPage::of(InvestigationRevision::historyOf($found), $request, static fn (InvestigationRevision $r): InvestigationRevision => $r);

        return new InvestigationRevisionPage(InvestigationPresenter::for($this->principal($request))->revisions($page['data']), $page['next_cursor']);
    }

    /**
     * Open an Investigation: `{question, entities?, window?, reason?}`. `entities` are the scope (`ENT-1`), `window` is
     * `{from?, until?}` and either end may be left out (unbounded). It starts open.
     */
    #[Response(201, 'The Investigation, at Revision 1', type: 'InvestigationData')]
    #[Response(403, 'Needs investigation.manage on the Incident')]
    #[Response(422, 'Invalid, or an unknown scope Entity')]
    #[RequiresCapability(Capability::InvestigationManage)]
    public function store(OpenInvestigationRequest $request, string $incident): JsonResponse
    {
        $opened = $this->investigations->open($this->incident($request), $request->content(), RevisionContext::forRequest($request, $request->reason()));

        return response()->json(InvestigationPresenter::for($this->principal($request))->current([$opened])[0], 201);
    }

    /** New Revision: send the whole content, the `based_on` Revision and a reason. Status moves only along `next_statuses` (422 `investigation.invalid_transition`); `concluded` needs a `conclusion`; 409 `version.stale`. */
    #[Response(200, 'The Investigation at its new Revision', type: 'InvestigationData')]
    #[Response(403, 'Needs investigation.manage on the Incident')]
    #[Response(409, 'Stale based_on', type: 'StaleInvestigation')]
    #[Response(422, 'Invalid, a status that cannot follow, or concluded without a conclusion')]
    #[RequiresCapability(Capability::InvestigationManage)]
    public function update(ReviseInvestigationRequest $request, string $incident, string $investigation): InvestigationData
    {
        $revised = $this->investigations->revise($this->find($request, $investigation), $request->content(), $request->basedOn(), RevisionContext::forRequest($request, $request->reason()));

        return InvestigationPresenter::for($this->principal($request))->current([$revised])[0];
    }

    /**
     * Link an Agent Run (`{kind: "agent_run", agent_run}`, omittable in an open Run) or an Assertion (`{kind: "assertion", assertion}`); `coverage_state_assertion` links an `entity_state` Assertion on coverage.
     * Linking again returns the existing link (200).
     */
    #[Response(201, 'The new link', type: 'InvestigationLinkData')]
    #[Response(200, 'Already linked', type: 'InvestigationLinkData')]
    #[Response(403, 'Needs investigation.manage on the Incident')]
    #[Response(422, 'Invalid, or the target is not part of this Incident')]
    #[RequiresCapability(Capability::InvestigationManage)]
    public function link(LinkInvestigationRequest $request, string $incident, string $investigation): JsonResponse
    {
        [$link, $created] = $this->investigations->link($this->find($request, $investigation), $request->kind(), $request->target(), RevisionContext::forRequest($request, null));

        return response()->json(InvestigationLinkData::fromLink($link->load('author')), $created ? 201 : 200);
    }

    /**
     * Remove a link (`?kind=` and `?agent_run=` or `?assertion=`, as when linking) so the Briefing stops listing it. The link stays in the audit log
     * and the target can be linked again. Unlinking what is not linked also answers 204.
     */
    #[Response(204, 'Unlinked')]
    #[Response(403, 'Needs investigation.manage on the Incident')]
    #[Response(422, 'The target does not exist in this Incident')]
    #[RequiresCapability(Capability::InvestigationManage)]
    public function unlink(LinkInvestigationRequest $request, string $incident, string $investigation): HttpResponse
    {
        $this->investigations->unlink($this->find($request, $investigation), $request->kind(), $request->target(), RevisionContext::forRequest($request, null));

        return response()->noContent();
    }

    /**
     * Raise an Open Question: something the Investigation has yet to find out.
     */
    #[Response(201, 'The Open Question', type: 'OpenQuestionData')]
    #[Response(403, 'Needs investigation.manage on the Incident')]
    #[RequiresCapability(Capability::InvestigationManage)]
    public function raise(RaiseQuestionRequest $request, string $incident, string $investigation): JsonResponse
    {
        $question = $this->investigations->raise($this->find($request, $investigation), $request->question(), RevisionContext::forRequest($request, null));

        return response()->json(OpenQuestionData::fromQuestion($question->load('raisedBy')), 201);
    }

    /**
     * Answer, drop or reopen an Open Question: `{status, answer?, version}`. `answered` needs the `answer`. 409 `version.stale`
     * (with the current question) when `version` is no longer the stored one.
     */
    #[Response(200, 'The Open Question', type: 'OpenQuestionData')]
    #[Response(403, 'Needs investigation.manage on the Incident')]
    #[Response(409, 'Stale version', type: 'StaleOpenQuestion')]
    #[Response(422, 'Invalid, or answered without an answer')]
    #[RequiresCapability(Capability::InvestigationManage)]
    public function settle(SettleQuestionRequest $request, string $incident, string $investigation, string $question): OpenQuestionData
    {
        $found = OpenQuestion::inInvestigation($this->find($request, $investigation), $question);
        $settled = $this->investigations->settle($found, $request->status(), $request->answer(), $request->integer('version'), RevisionContext::forRequest($request, null));

        return OpenQuestionData::fromQuestion($settled->load('raisedBy'));
    }

    /** The Investigation itself, 404 when it had not been recorded at `$at`. */
    private function recordedBy(Investigation $investigation, ?CarbonImmutable $at): Investigation
    {
        if ($at !== null && $investigation->revisionAsOf($at) === null) {
            throw new ApiException(404, 'investigation.not_yet_recorded', 'This Investigation had not been recorded at that time.');
        }

        return $investigation;
    }

    private function find(Request $request, string $investigation): Investigation
    {
        return Investigation::inIncident($this->incident($request), $investigation);
    }
}
