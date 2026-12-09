<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assertions\Assertion;
use App\Assertions\AssertionListing;
use App\Assertions\AssertionParser;
use App\Assertions\AssertionPresenter;
use App\Assertions\AssertionRefusal;
use App\Assertions\AssertionRefused;
use App\Assertions\AssertionRevision;
use App\Assertions\Assertions;
use App\Data\AssertionData;
use App\Data\AssertionPage;
use App\Data\AssertionRevisionPage;
use App\Data\AssessmentResult;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\RequestInput;
use App\Http\Requests\AsOfRequest;
use App\Http\Requests\AssertionListRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Reviews\Disposition;
use App\Revisions\RevisionContext;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Assertions of one Incident (ADR 0041, 0043, 0045): typed claims, each Revision fixed, supported or contradicted by named
 * Observations and Revisions of other Assertions. Reviews and Disposition are in `ReviewController`.
 */
final class AssertionController extends Controller
{
    public function __construct(private readonly AssertionParser $parser, private readonly Assertions $assertions) {}

    /**
     * The Incident's Assertions, by reference. `type` keeps one type, `withdrawn` one state, `disposition` and `review_status` keep those
     * derived from Reviews. With `as_of` (an instant) each is shown, and filtered, as recorded then; those not yet recorded are left out.
     */
    #[Response(200, 'A page of Assertions', type: 'AssertionPage')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function index(AssertionListRequest $request, string $incident): AssertionPage
    {
        $asOf = $request->asOf();
        $query = AssertionListing::query($this->incident($request), $request->type(), $request->withdrawn(), $request->disposition(), $request->reviewStatus(), $asOf);
        $page = CursorPage::of($query, $request, static fn (Assertion $a): Assertion => $a);

        return new AssertionPage(AssertionPresenter::for($this->principal($request))->assertions($page['data'], $asOf), $page['next_cursor']);
    }

    /**
     * One Assertion by UUID or reference (`AST-1`). With `as_of` it is the Revision in force then, with the Assessments made by
     * then: 404 `assertion.not_yet_recorded` if none. `revision.id` is the `based_on` for a change.
     */
    #[Response(200, 'The Assertion', type: 'AssertionData')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[Response(404, 'No such Assertion on the Incident, or not yet recorded at as_of')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function show(AsOfRequest $request, string $incident, string $assertion): AssertionData
    {
        $asOf = $request->asOf();
        $found = Assertion::inIncident($this->incident($request), $assertion);

        $data = AssertionPresenter::for($this->principal($request))->assertions([$found], $asOf)[0] ?? null;
        if ($data === null) {
            throw new ApiException(404, 'assertion.not_yet_recorded', 'This Assertion had not been recorded at that time.');
        }

        return $data;
    }

    /**
     * Every Revision of the Assertion, newest first: its content, support links, who recorded it, in which Agent Run and why.
     */
    #[Response(200, 'A page of Revisions', type: 'AssertionRevisionPage')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function revisions(Request $request, string $incident, string $assertion): AssertionRevisionPage
    {
        $found = Assertion::inIncident($this->incident($request), $assertion);
        $page = CursorPage::of(AssertionRevision::historyOf($found), $request, static fn (AssertionRevision $r): AssertionRevision => $r);

        return new AssertionRevisionPage(AssertionPresenter::for($this->principal($request))->revisions($page['data']), $page['next_cursor']);
    }

    /**
     * Propose an Assertion: `{type, statement, details?, subject?, object?, occurred?, mitre_techniques?, links?, assessment?, reason?}`; `details` is checked against the JSON Schema of `type`.
     * `links` are `{relation, observation}` or `{relation, assertion, revision}`; with none it is a Hypothesis and its Assessment can only be `unknown`. 422 names problems by JSON pointer.
     */
    #[Response(201, 'The Assertion, at Revision 1', type: 'AssertionData')]
    #[Response(403, 'Needs assertion.propose on the Incident')]
    #[Response(422, 'The proposal is invalid: errors maps JSON pointers to messages')]
    #[RequiresCapability(Capability::AssertionPropose)]
    public function store(Request $request, string $incident): JsonResponse
    {
        $on = $this->incident($request);
        $parsed = $this->parser->parse(RequestInput::jsonBody($request), $on, $this->principal($request), false);
        if ($parsed->payload === null) {
            throw new ApiException(422, 'validation.failed', 'The Assertion is invalid: see errors.', $parsed->errors);
        }

        $assertion = $this->assertions->propose($on, $parsed->payload, $parsed->assessment, RevisionContext::forRequest($request, $parsed->reason));

        return response()->json($this->present($request, $assertion), 201);
    }

    /** New Revision: send the whole content, the `based_on` Revision and a reason. 409 `version.stale` (current Assertion) or `assertion.withdrawn`; 422 `assertion.link_cycle` when a link makes it depend on itself; 403 `assertion.not_author` unless the caller proposed it or is a Reviewer. */
    #[Response(200, 'The Assertion at its new Revision', type: 'AssertionData')]
    #[Response(403, 'Needs assertion.propose on the Incident and to be the proposer, or assertion.review')]
    #[Response(409, 'Stale based_on (StaleAssertion) or withdrawn', type: 'StaleAssertion')]
    #[Response(422, 'The revision is invalid, or a link closes a loop')]
    #[RequiresCapability(Capability::AssertionPropose, or: Capability::AssertionReview)]
    public function update(Request $request, string $incident, string $assertion): AssertionData
    {
        $found = Assertion::inIncident($this->incident($request), $assertion);
        $this->requireAuthorOrReviewer($request, $found);
        $parsed = $this->parser->parse(RequestInput::jsonBody($request), $this->incident($request), $this->principal($request), true);
        if ($parsed->payload === null || $parsed->basedOn === null) {
            throw new ApiException(422, 'validation.failed', 'The Assertion is invalid: see errors.', $parsed->errors);
        }

        $revised = $this->assertions->revise($found, $parsed->payload, $parsed->assessment, $parsed->basedOn, RevisionContext::forRequest($request, $parsed->reason));

        return $this->present($request, $revised);
    }

    /**
     * Withdraw the Assertion, as its proposer only: a new Revision marked withdrawn, with the reason. It stays on record and cannot
     * be revised again. Withdrawing twice changes nothing. 403 `assertion.not_proposer` for anyone else.
     */
    #[Response(200, 'The Assertion, withdrawn', type: 'AssertionData')]
    #[Response(403, 'Needs assertion.propose on the Incident, and to be the proposer')]
    #[Response(409, 'Stale based_on', type: 'StaleAssertion')]
    #[RequiresCapability(Capability::AssertionPropose)]
    public function withdraw(Request $request, string $incident, string $assertion): JsonResponse
    {
        $found = Assertion::inIncident($this->incident($request), $assertion);
        [$basedOn, $reason, $errors] = $this->parser->parseWithdrawal(RequestInput::jsonBody($request));
        if ($basedOn === null) {
            throw new ApiException(422, 'validation.failed', 'The withdrawal is invalid: see errors.', $errors);
        }

        return response()->json($this->present($request, $this->assertions->withdraw($found, $basedOn, RevisionContext::forRequest($request, $reason))));
    }

    /**
     * Assess the current Revision: `{based_on, confidence, rationale, method}`; 409 `version.stale` if `based_on` is no longer current.
     * Low, medium or high need a supporting link (422 `assertion.unsupported`). Assessments are insert-only: each author's latest one is shown. Only the proposer or a Reviewer may assess (403 `assertion.not_author`).
     */
    #[Response(201, 'The Assessment and the Assertion', type: 'AssessmentResult')]
    #[Response(403, 'Needs assertion.propose on the Incident and to be the proposer, or assertion.review')]
    #[Response(409, 'Stale based_on', type: 'StaleAssertion')]
    #[Response(422, 'The Assessment is invalid, or unsupported by the links')]
    #[RequiresCapability(Capability::AssertionPropose, or: Capability::AssertionReview)]
    public function assess(Request $request, string $incident, string $assertion): JsonResponse
    {
        $found = Assertion::inIncident($this->incident($request), $assertion);
        $this->requireAuthorOrReviewer($request, $found);
        [$assessment, $basedOn, $errors] = $this->parser->parseAssessment(RequestInput::jsonBody($request));
        if ($assessment === null || $basedOn === null) {
            throw new ApiException(422, 'validation.failed', 'The Assessment is invalid: see errors.', $errors);
        }

        $record = $this->assertions->assess($found, $basedOn, $assessment, RevisionContext::forRequest($request, null));
        $data = $this->present($request, $found);
        $made = collect($data->assessments)->first(static fn ($a): bool => $a->id === $record->id);
        assert($made !== null);

        return response()->json(new AssessmentResult($made, $data), 201);
    }

    private function requireAuthorOrReviewer(Request $request, Assertion $assertion): void
    {
        $principal = $this->principal($request);
        $reviewer = ! $principal->isAgent() && Standing::of($principal)->can(Capability::AssertionReview, $this->incident($request));
        if ($assertion->proposerId() !== $principal->id && ! $reviewer) {
            throw new AssertionRefused(AssertionRefusal::NotAuthor);
        }
    }

    private function present(Request $request, Assertion $assertion): AssertionData
    {
        return AssertionPresenter::for($this->principal($request))->assertions([$assertion->load('incident')])[0];
    }
}
