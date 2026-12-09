<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Data\AssertionPage;
use App\Data\ReviewPage;
use App\Data\ReviewResult;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Incidents\Capability;
use App\Reviews\Review;
use App\Reviews\ReviewDecision;
use App\Reviews\Reviews;
use App\Reviews\ReviewStates;
use App\Revisions\RevisionContext;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reviews of Assertions (ADR 0041, 0043): a Reviewer accepts, disputes, refutes or supersedes one Revision. Disposition and review
 * status are derived from the Reviews and shown on every Assertion; this adds the history and the queue of what needs a Reviewer.
 */
final class ReviewController extends Controller
{
    public function __construct(private readonly Reviews $reviews) {}

    /**
     * The Assertions of the Incident that need a Reviewer: never reviewed, or stale (reviewed against an earlier Revision, or with a
     * Retraction, Clock-skew Correction or refutation behind it since). Withdrawn Assertions are left out. Each carries
     * `support_changes` and `independent_support`.
     */
    #[Response(200, 'A page of Assertions needing review', type: 'AssertionPage')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function queue(Request $request, string $incident): AssertionPage
    {
        $on = $this->incident($request);
        $ids = [];
        foreach ((new ReviewStates)->forIncident($on) as $id => $state) {
            $state->needsReview() && $ids[] = $id;
        }
        $query = Assertion::query()->with('incident')->where('incident_id', $on->id)->whereIn('id', $ids);

        $page = CursorPage::of($query->orderBy('reference_number'), $request, static fn (Assertion $a): Assertion => $a);

        return new AssertionPage(AssertionPresenter::for($this->principal($request))->assertions($page['data']), $page['next_cursor']);
    }

    /** Every Review of the Assertion, newest first, across all its Revisions. */
    #[Response(200, 'A page of Reviews', type: 'ReviewPage')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function index(Request $request, string $incident, string $assertion): ReviewPage
    {
        $found = $this->find($request, $assertion);
        $page = CursorPage::of(Review::query()->where('assertion_id', $found->id)->with(['reviewer', 'supersededBy'])->orderByDesc('recorded_at')->orderByDesc('id'), $request, static fn (Review $r): Review => $r);

        return new ReviewPage(AssertionPresenter::reviews($page['data']), $page['next_cursor']);
    }

    /**
     * Review an Assertion (`review_assertion`): `{based_on, decision, rationale, superseded_by?}`. `decision` is accept, dispute, refute
     * or supersede; `based_on` is the Revision you read (409 `version.stale` with the current Assertion if it moved on); `superseded_by`
     * names the Assertion that replaces this one and goes only with supersede. Only a Reviewer may (403), never an Agent (403
     * `assertion.agent_cannot_review`), and a person may review their own Assertion. Sending the same Review again changes nothing.
     */
    #[Response(201, 'The Review and the Assertion', type: 'ReviewResult')]
    #[Response(403, 'Needs assertion.review on the Incident, and not an Agent')]
    #[Response(409, 'Stale based_on (StaleAssertion) or withdrawn', type: 'StaleAssertion')]
    #[Response(422, 'The Review is invalid')]
    #[RequiresCapability(Capability::AssertionReview)]
    public function store(Request $request, string $incident, string $assertion): JsonResponse
    {
        $found = $this->find($request, $assertion);
        $request->validate([
            'based_on' => ['required', 'uuid'],
            'decision' => ['required', Rule::enum(ReviewDecision::class)],
            'rationale' => ['required', 'string', 'max:10000', 'regex:/\S/'],
            'superseded_by' => ['sometimes', 'nullable', 'string'],
        ]);
        $decision = $request->enum('decision', ReviewDecision::class);
        assert($decision instanceof ReviewDecision);
        $replacement = null;
        if ($request->filled('superseded_by')) {
            $replacement = $decision === ReviewDecision::Supersede
                ? Assertion::query()->where('incident_id', $found->incident_id)->whereIdOrReference($request->string('superseded_by')->toString())->first()
                : null;
            if ($replacement === null || $replacement->id === $found->id) {
                throw new ApiException(422, 'validation.failed', 'The Review is invalid: see errors.', ['/superseded_by' => ['Name another Assertion of this Incident, and only with the supersede decision.']]);
            }
        }

        $review = $this->reviews->record($found, $request->string('based_on')->toString(), $decision, $request->string('rationale')->toString(), $replacement, RevisionContext::forRequest($request, null));
        $data = AssertionPresenter::for($this->principal($request))->assertions([$found->load('incident')])[0];

        return response()->json(new ReviewResult(AssertionPresenter::reviews([$review->load(['reviewer', 'supersededBy'])])[0], $data), 201);
    }

    private function find(Request $request, string $reference): Assertion
    {
        return Assertion::query()->with('incident')->where('incident_id', $this->incident($request)->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }
}
