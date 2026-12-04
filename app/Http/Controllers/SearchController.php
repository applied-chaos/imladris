<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SearchResultsData;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Search\IncidentSearch;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class SearchController extends Controller
{
    public function __construct(private readonly IncidentSearch $search) {}

    /**
     * Find records in this Incident by code, name or natural key (Observations), Relationship type, Finding statement, Verdict code, or Evidence code, title or hash prefix. Restricted Evidence matches by code only and its title is withheld from members who are not named.
     */
    #[Response(200, 'Hits grouped by kind, at most eight each', type: 'SearchResultsData')]
    public function __invoke(Request $request, string $code): SearchResultsData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return $this->search->search($access->incident, $principal, $request->string('q')->toString());
    }
}
