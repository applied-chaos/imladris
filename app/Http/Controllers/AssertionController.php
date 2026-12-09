<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assertions\Assertion;
use App\Assertions\AssertionParser;
use App\Assertions\AssertionPresenter;
use App\Assertions\AssertionRevision;
use App\Assertions\Assertions;
use App\Assertions\AssertionType;
use App\Data\AssertionData;
use App\Data\AssertionPage;
use App\Data\AssertionRevisionPage;
use App\Data\AssessmentResult;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Incidents\Capability;
use App\Reviews\Disposition;
use App\Reviews\ReviewStates;
use App\Reviews\ReviewStatus;
use App\Revisions\RevisionContext;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use JsonException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Assertions of one Incident (ADR 0041, 0043, 0045): typed claims, each Revision fixed, supported or contradicted by named
 * Observations and Revisions of other Assertions. Reviews and Disposition are in `ReviewController`.
 */
final class AssertionController extends Controller
{
    public function __construct(private readonly AssertionParser $parser, private readonly Assertions $assertions) {}

    /**
     * The Incident's Assertions, by reference. `type` keeps one type (by its current type), `withdrawn` one state, `disposition` and `review_status` keep those derived from Reviews. With `as_of`
     * (an instant) each is shown as recorded then and those not yet recorded are left out.
     */
    #[Response(200, 'A page of Assertions', type: 'AssertionPage')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function index(Request $request, string $incident): AssertionPage
    {
        $request->validate(['type' => ['sometimes', Rule::enum(AssertionType::class)], 'withdrawn' => ['sometimes', 'boolean'], 'as_of' => ['sometimes', 'date'], 'disposition' => ['sometimes', Rule::enum(Disposition::class)], 'review_status' => ['sometimes', Rule::enum(ReviewStatus::class)]]);
        $asOf = $request->filled('as_of') ? CarbonImmutable::parse($request->string('as_of')->toString(), 'UTC') : null;
        $on = $this->incident($request);
        $query = Assertion::query()->with('incident')->where('incident_id', $on->id);
        if ($request->filled('disposition') || $request->filled('review_status')) {
            $disposition = $request->filled('disposition') ? Disposition::from($request->string('disposition')->toString()) : null;
            $status = $request->filled('review_status') ? ReviewStatus::from($request->string('review_status')->toString()) : null;
            $query->whereIn('id', (new ReviewStates)->assertionIds($on, $disposition, $status, $asOf));
        }
        $request->filled('type') && $query->where('type', $request->string('type')->toString());
        $request->has('withdrawn') && $query->where('withdrawn', $request->boolean('withdrawn'));
        $asOf === null || $query->where('created_at', '<=', $asOf);

        $page = CursorPage::of($query->orderBy('reference_number'), $request, static fn (Assertion $a): Assertion => $a);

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
    public function show(Request $request, string $incident, string $assertion): AssertionData
    {
        $request->validate(['as_of' => ['sometimes', 'date']]);
        $asOf = $request->filled('as_of') ? CarbonImmutable::parse($request->string('as_of')->toString(), 'UTC') : null;
        $found = $this->find($request, $assertion);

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
        $found = $this->find($request, $assertion);
        $page = CursorPage::of(AssertionRevision::query()->where('record_id', $found->id)->with('author')->orderByDesc('number'), $request, static fn (AssertionRevision $r): AssertionRevision => $r);

        return new AssertionRevisionPage(AssertionPresenter::for($this->principal($request))->revisions($page['data']), $page['next_cursor']);
    }

    /**
     * Propose an Assertion (`submit_assertion`): `{type, statement, details?, subject?, object?, occurred?, mitre_techniques?, links?,
     * assessment?, reason?}`. `details` is checked against the JSON Schema of `type`; `links` name an Observation of this Incident
     * (`{relation, observation}`) or one Revision of another Assertion (`{relation, assertion, revision}`). With no supporting link it
     * is a Hypothesis (`hypothesis: true`), and its Assessment can only be `unknown`. 422 names every problem by JSON pointer.
     */
    #[Response(201, 'The Assertion, at Revision 1', type: 'AssertionData')]
    #[Response(403, 'Needs assertion.propose on the Incident')]
    #[Response(422, 'The proposal is invalid: errors maps JSON pointers to messages')]
    #[RequiresCapability(Capability::AssertionPropose)]
    public function store(Request $request, string $incident): JsonResponse
    {
        $on = $this->incident($request);
        $parsed = $this->parser->parse($this->body($request), $on, $this->principal($request), false);
        if ($parsed->payload === null) {
            throw new ApiException(422, 'validation.failed', 'The Assertion is invalid: see errors.', $parsed->errors);
        }

        $assertion = $this->assertions->propose($on, $parsed->payload, $parsed->assessment, RevisionContext::forRequest($request, $parsed->reason));

        return response()->json($this->present($request, $assertion), 201);
    }

    /**
     * Record a new Revision: send the whole new content, the Revision you read as `based_on`, and a reason. 409 `version.stale`
     * (with the current Assertion) when it has moved on, 409 `assertion.withdrawn`, 422 `assertion.link_cycle` when a link would
     * make the Assertion depend on itself. Earlier Revisions, and the links made against them, stay as they were.
     */
    #[Response(200, 'The Assertion at its new Revision', type: 'AssertionData')]
    #[Response(403, 'Needs assertion.propose on the Incident')]
    #[Response(409, 'Stale based_on (StaleAssertion) or withdrawn', type: 'StaleAssertion')]
    #[Response(422, 'The revision is invalid, or a link closes a loop')]
    #[RequiresCapability(Capability::AssertionPropose)]
    public function update(Request $request, string $incident, string $assertion): AssertionData
    {
        $found = $this->find($request, $assertion);
        $parsed = $this->parser->parse($this->body($request), $this->incident($request), $this->principal($request), true);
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
        $found = $this->find($request, $assertion);
        [$basedOn, $reason, $errors] = $this->parser->parseWithdrawal($this->body($request));
        if ($basedOn === null) {
            throw new ApiException(422, 'validation.failed', 'The withdrawal is invalid: see errors.', $errors);
        }

        return response()->json($this->present($request, $this->assertions->withdraw($found, $basedOn, RevisionContext::forRequest($request, $reason))));
    }

    /**
     * Record an Assessment of the current Revision (`record_assessment`): `{based_on, confidence, rationale, method}`. `based_on` is
     * the Revision you judged; 409 `version.stale` if it is no longer current. Low, medium or high need at least one supporting link
     * (422 `assertion.unsupported`). A later Assessment of the same Revision supersedes this one; neither is deleted.
     */
    #[Response(201, 'The Assessment and the Assertion', type: 'AssessmentResult')]
    #[Response(403, 'Needs assertion.propose on the Incident')]
    #[Response(409, 'Stale based_on', type: 'StaleAssertion')]
    #[Response(422, 'The Assessment is invalid, or unsupported by the links')]
    #[RequiresCapability(Capability::AssertionPropose)]
    public function assess(Request $request, string $incident, string $assertion): JsonResponse
    {
        $found = $this->find($request, $assertion);
        [$assessment, $basedOn, $errors] = $this->parser->parseAssessment($this->body($request));
        if ($assessment === null || $basedOn === null) {
            throw new ApiException(422, 'validation.failed', 'The Assessment is invalid: see errors.', $errors);
        }

        $record = $this->assertions->assess($found, $basedOn, $assessment, RevisionContext::forRequest($request, null));
        $data = $this->present($request, $found);
        $made = collect($data->assessments)->first(static fn ($a): bool => $a->id === $record->id);
        assert($made !== null);

        return response()->json(new AssessmentResult($made, $data), 201);
    }

    private function find(Request $request, string $reference): Assertion
    {
        $incident = $this->incident($request);

        return Assertion::query()->with('incident')->where('incident_id', $incident->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }

    private function present(Request $request, Assertion $assertion): AssertionData
    {
        return AssertionPresenter::for($this->principal($request))->assertions([$assertion->load('incident')])[0];
    }

    /** The request body decoded with objects, so an empty `{}` in `details` is not mistaken for a list. */
    private function body(Request $request): mixed
    {
        try {
            return json_decode($request->getContent(), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(422, 'validation.failed', 'The body is not valid JSON.');
        }
    }
}
