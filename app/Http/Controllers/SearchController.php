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
     * Find records, best match first (`limit` 1 to 200, `cursor`): `q` is a reference or UUID (that exact record) or words (whole tokens, so IPs and hashes match); `namespace` with `identifier` finds the Entity that held it.
     * Filters: `incident`, `entity`, `kind`, `type`, `from`, `to`, `confidence`, `disposition`, `review_status`; Restricted Evidence never matches words (`content_withheld` by reference); no total.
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
