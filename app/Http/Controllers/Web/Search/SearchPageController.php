<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Search;

use App\Data\SearchPageData;
use App\Data\SearchQueryData;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Incidents\Capability;
use App\Search\Search;
use Inertia\Inertia;
use Inertia\Response;

final class SearchPageController extends Controller
{
    #[RequiresCapabilityAnywhere(Capability::IncidentView)]
    public function __invoke(SearchRequest $request): Response
    {
        $filter = $request->filter();
        $results = $filter->hasCriteria()
            ? Search::for($this->principal($request))->page($filter, $request->filled('cursor') ? $request->string('cursor')->toString() : null, CursorPage::DEFAULT_LIMIT)
            : null;
        $text = static fn (string $key): string => $request->string($key)->toString();

        return Inertia::render('Search/Index', ['search' => new SearchPageData(
            new SearchQueryData(
                $text('q'), $text('namespace'), $text('identifier'), $text('at'), $text('incident'), $text('entity'), $text('kind'),
                $text('type'), $text('from'), $text('to'), $text('confidence'), $text('disposition'), $text('review_status'),
            ),
            $results,
        )]);
    }
}
