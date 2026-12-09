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
use App\Http\Api\CursorPage;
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
use App\Investigations\InvestigationStatus;
use App\Investigations\OpenQuestion;
use App\Revisions\RevisionContext;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Investigations: a question in an Incident with a scope, Open Questions, and links to the Agent Runs and Assertions that worked
 * on it (PRD FR-19). The Briefing is the one read a fresh Agent starts from. Every change to an Investigation is a new immutable
 * Revision (ADR 0041); Open Questions are versioned records.
 */
final class InvestigationController extends Controller
{
    public function __construct(private readonly Investigations $investigations) {}

    /**
     * The Incident's Investigations, by reference. `status` filters.
     */
    #[Response(200, 'A page of Investigations', type: 'InvestigationPage')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function index(Request $request, string $incident): InvestigationPage
    {
        $request->validate(['status' => ['sometimes', Rule::enum(InvestigationStatus::class)]]);
        $query = Investigation::query()->select('investigations.*')->with(['current.author', 'incident'])
            ->join('investigation_revisions as current_revision', 'current_revision.id', '=', 'investigations.current_revision_id')
            ->where('investigations.incident_id', $this->incident($request)->id)
            ->orderBy('investigations.reference_number');
        $request->filled('status') && $query->whereRaw("current_revision.payload->>'status' = ?", [$request->string('status')->toString()]);

        $page = CursorPage::of($query, $request, static fn (Investigation $investigation): Investigation => $investigation);

        return new InvestigationPage(InvestigationPresenter::for($this->principal($request))->current($page['data']), $page['next_cursor']);
    }

    /**
     * One Investigation by UUID or reference (`INV-1`).
     */
    #[Response(200, 'The Investigation', type: 'InvestigationData')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[Response(404, 'No such Investigation in the Incident')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function show(Request $request, string $incident, string $investigation): InvestigationData
    {
        return InvestigationPresenter::for($this->principal($request))->current([$this->find($request, $investigation)])[0];
    }

    /**
     * Everything a fresh Agent needs to resume the Investigation, in one read: the Incident, the Investigation and the Revision to
     * build on, scope Entities with identifiers, every Open Question, the Agent Runs that worked on it, the Assertions it links
     * with their support, and its Revision history with reasons. Start here, not from the Incident's lists.
     */
    #[Response(200, 'The Briefing', type: 'BriefingData')]
    #[Response(403, 'Needs investigation.read on the Incident')]
    #[Response(404, 'No such Investigation in the Incident')]
    #[RequiresCapability(Capability::InvestigationRead)]
    public function briefing(Request $request, string $incident, string $investigation): BriefingData
    {
        return BriefingBuilder::for($this->principal($request))->build($this->find($request, $investigation));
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
        $page = CursorPage::of(InvestigationRevision::query()->where('record_id', $found->id)->with('author')->orderByDesc('number'), $request, static fn (InvestigationRevision $r): InvestigationRevision => $r);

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

    /**
     * Record a new Revision: send its whole new content, the Revision you read as `based_on`, and a reason. The status may only
     * move along `next_statuses` (422 `investigation.invalid_transition`) and `concluded` needs a `conclusion`; 409
     * `version.stale` (with the current Investigation) when it has moved on.
     */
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
     * Link an Agent Run (`{kind: "agent_run", agent_run}`, its id; an Agent in an open Run may leave it out to link that one) or an
     * Assertion (`{kind: "assertion", assertion}`, UUID or `AST-1`) of this Incident. `{kind: "coverage_state_assertion", assertion}`
     * links an `entity_state` Assertion about the coverage dimension: what the Investigation has looked at; the Briefing lists it
     * in `coverage`. Linking again returns the existing link (200).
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
        $found = OpenQuestion::query()->where('investigation_id', $this->find($request, $investigation)->id)->whereKey($question)->firstOr(static fn () => abort(404));
        $settled = $this->investigations->settle($found, $request->status(), $request->answer(), $request->integer('version'), RevisionContext::forRequest($request, null));

        return OpenQuestionData::fromQuestion($settled->load('raisedBy'));
    }

    private function find(Request $request, string $investigation): Investigation
    {
        return Investigation::query()->with('incident')->where('incident_id', $this->incident($request)->id)->whereIdOrReference($investigation)->firstOr(static fn () => abort(404));
    }
}
