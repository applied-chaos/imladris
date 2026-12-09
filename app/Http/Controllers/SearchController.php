<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SearchPage;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\Requests\SearchRequest;
use App\Incidents\Capability;
use App\Search\Search;
use Dedoc\Scramble\Attributes\Response;

/** Search across every Incident the caller may read (PRD FR-13). */
final class SearchController extends Controller
{
    /**
     * Find records by what they say or what they are called, best match first, in pages (`limit` 1 to 200, default 50, and `cursor`).
     * `q` is a display reference or UUID (`OBS-12`, any case: that exact record, every kind, ignoring all filters but `incident` and
     * `kind`) or words: PostgreSQL full-text over Observation summaries and fields, Assertion statements, Evidence paths and Entity
     * names, where `"a phrase"`, `or` and `-excluded` work and a token is matched whole (an IP address, a hash, a host name).
     * `namespace` with `identifier` (and `at`, default now) finds the Entity that held that identifier then, following merges, and
     * the Observations, Assertions and Actions about it. Filters: `incident` (INC-1), `entity` (ENT-1, counting Entities merged into
     * it), `kind`, `type` (an OCSF class name, an Assertion type or an Action purpose), `from` and `to` (records whose interval overlaps
     * the window; Observation times are skew-corrected), and for Assertions `confidence`, `disposition` and `review_status`. A filter a
     * kind cannot honour leaves that kind out. At least one of `q`, `identifier`, `incident`, `entity`, `type`, `from`, `to`,
     * `confidence`, `disposition` or `review_status` is needed. Only what you may read is returned: an Observation that cites
     * Restricted Evidence you may not read never matches words and shows `content_withheld` when found by reference; there is no total.
     */
    #[Response(200, 'A page of results', type: 'SearchPage')]
    #[Response(403, 'Needs a Role on some Incident')]
    #[Response(422, 'Nothing to search for (`search.empty`), or an invalid filter')]
    #[RequiresCapabilityAnywhere(Capability::IncidentView)]
    public function __invoke(SearchRequest $request): SearchPage
    {
        $filter = $request->filter();
        if (! $filter->hasCriteria()) {
            throw new ApiException(422, 'search.empty', 'Say what to search for: q, an identifier, or a filter such as incident or entity.');
        }

        return Search::for($this->principal($request))->page($filter, $request->filled('cursor') ? $request->string('cursor')->toString() : null, $request->integer('limit', CursorPage::DEFAULT_LIMIT));
    }
}
