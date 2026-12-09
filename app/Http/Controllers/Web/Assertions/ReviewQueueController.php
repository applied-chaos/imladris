<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Assertions;

use App\Assertions\Assertion;
use App\Assertions\AssertionListing;
use App\Assertions\AssertionPresenter;
use App\Data\IncidentData;
use App\Data\RedactionReviewData;
use App\Data\ReviewQueueData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Redactions\RedactionReview;
use App\Reviews\ReviewState;
use App\Reviews\ReviewStates;
use App\Reviews\ReviewStatus;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReviewQueueController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::AssertionRead)]
    public function __invoke(Request $request, string $incident): Response
    {
        $on = $this->incident($request);
        $states = array_filter((new ReviewStates)->forIncident($on), static fn (ReviewState $s): bool => $s->needsReview());
        $stale = array_keys(array_filter($states, static fn (ReviewState $s): bool => $s->status === ReviewStatus::Stale));
        $ids = array_keys($states);

        $found = AssertionListing::among($on, $ids)->get()->all();
        usort($found, static fn (Assertion $a, Assertion $b): int => [! in_array($a->id, $stale, true), $a->reference_number] <=> [! in_array($b->id, $stale, true), $b->reference_number]);

        return Inertia::render('Assertions/ReviewQueue', ['queue' => new ReviewQueueData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            AssertionPresenter::for($this->principal($request))->assertions(array_slice($found, 0, self::LIMIT)),
            count($found) > self::LIMIT,
            array_values(RedactionReview::listing($on, true)->limit(self::LIMIT)->get()->map(RedactionReviewData::fromReview(...))->all()),
        )]);
    }
}
