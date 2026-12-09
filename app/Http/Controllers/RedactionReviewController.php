<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Assertions\AssertionRefusal;
use App\Assertions\AssertionRefused;
use App\Data\RedactionReviewData;
use App\Data\RedactionReviewPage;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Requests\ClearRedactionRequest;
use App\Incidents\Capability;
use App\Redactions\RedactionReview;
use App\Redactions\RedactionReviews;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The redaction reviews of an Incident (ADR 0053): Assertions and Published Reports a Purge may have left quoting removed content.
 */
final class RedactionReviewController extends Controller
{
    public function __construct(private readonly RedactionReviews $reviews) {}

    /**
     * The Incident's redaction reviews, oldest first; `?open=1` keeps those not yet cleared.
     */
    #[Response(200, 'A page of redaction reviews', type: 'RedactionReviewPage')]
    #[Response(403, 'Needs assertion.read on the Incident')]
    #[RequiresCapability(Capability::AssertionRead)]
    public function index(Request $request, string $incident): RedactionReviewPage
    {
        $page = CursorPage::of(
            RedactionReview::listing($this->incident($request), $request->boolean('open')),
            $request,
            static fn (RedactionReview $review): RedactionReviewData => RedactionReviewData::fromReview($review),
        );

        return new RedactionReviewPage($page['data'], $page['next_cursor']);
    }

    /**
     * Clear a redaction review with a note saying what the Reviewer decided (revised the Assertion, nothing to redact). Reviewers only,
     * never an Agent; clearing a cleared review changes nothing.
     */
    #[Response(200, 'The cleared review', type: 'RedactionReviewData')]
    #[Response(403, 'Needs assertion.review on the Incident, and not an Agent')]
    #[RequiresCapability(Capability::AssertionReview)]
    public function clear(ClearRedactionRequest $request, string $incident, string $review): JsonResponse
    {
        if ($this->principal($request)->isAgent()) {
            throw new AssertionRefused(AssertionRefusal::AgentCannotReview);
        }
        $found = RedactionReview::inIncident($this->incident($request), $review);
        $cleared = $this->reviews->clear($found, $request->note(), $this->principal($request));

        return response()->json(RedactionReviewData::fromReview($cleared->load(RedactionReview::RELATIONS)));
    }
}
