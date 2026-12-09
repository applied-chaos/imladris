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
     * The Incident's timeline, oldest first, in pages of placed items (`limit` 1 to 200, default 50, and `cursor`). Items sit on a
     * `track` (attacker, exfiltration, defender, remediation, investigation). An item whose time is not known is never placed:
     * `unknown` lists those, on the first page only. Observation times are skew-corrected with a marker (`time.skew`); Assertion
     * and Action times are as given. A kind the caller may not read is absent, and Restricted content is withheld as it is for
     * Observations. Filters: `entity` (ENT-1, counting Entities merged into it), `kind`, `track`, `type` (an OCSF class name, an Assertion type or an
     * Action purpose), `confidence` and `review_status` (Assertions only), `from` and `to` (items whose interval overlaps the
     * window), and `as_of` (the Incident as recorded then).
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
