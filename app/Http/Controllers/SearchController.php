<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SearchResultsData;
use App\Http\Access\RequiresRole;
use App\Http\Requests\SearchRequest;
use App\Incidents\Role;
use App\Search\IncidentSearch;
use Dedoc\Scramble\Attributes\Response;

final class SearchController extends Controller
{
    public function __construct(private readonly IncidentSearch $search) {}

    /**
     * Find records in this Incident by code, name or natural key (Observations), Relationship type, Finding statement, Verdict code, or Evidence code, title or hash prefix. Restricted Evidence matches by code only and its title is withheld from members who are not named.
     */
    #[Response(200, 'Hits grouped by kind, at most eight each', type: 'SearchResultsData')]
    #[RequiresRole(Role::Viewer)]
    public function __invoke(SearchRequest $request, string $code): SearchResultsData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);

        return $this->search->search($access->incident, $principal, $request->string('q')->toString());
    }
}
