<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\TimelinePage;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Requests\TimelineRequest;
use App\Incidents\Capability;
use App\Timeline\Timeline;
use Dedoc\Scramble\Attributes\Response;

/** The master timeline of an Incident (PRD FR-08): Observations, Assertions and Actions on parallel tracks, read-only. */
final class TimelineController extends Controller
{
    /**
     * The Incident's timeline, oldest first, in pages of placed items (`limit` 1 to 200, default 50, `cursor`) on a `track`; items with no known time are in `unknown` on the first page only.
     * Observation times are skew-corrected (`time.skew`); unreadable kinds are absent and Restricted content is withheld. Filters: `entity`, `kind`, `track`, `type`, `confidence`, `review_status`, `from`, `to`, `as_of`.
     */
    #[Response(200, 'A page of the timeline', type: 'TimelinePage')]
    #[Response(403, 'Needs timeline.read on the Incident')]
    #[RequiresCapability(Capability::TimelineRead)]
    public function __invoke(TimelineRequest $request, string $incident): TimelinePage
    {
        if ($request->entityUnknown()) {
            return new TimelinePage([], [], false, false, null);
        }

        return Timeline::for($this->principal($request))->page($this->incident($request), $request->filter(), $request->query('cursor') === null ? null : $request->string('cursor')->toString(), $request->integer('limit', CursorPage::DEFAULT_LIMIT));
    }
}
