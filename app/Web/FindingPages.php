<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\FindingListData;
use App\Data\FindingListPageData;
use App\Filters\FilterException;
use App\Findings\FindingPresenter;
use App\Findings\SupportFilter;
use App\Incidents\IncidentAccess;
use App\Models\Principal;

/** The Findings list, one page at a time; Support is walked for every Finding, so the page is cut after it. */
final class FindingPages
{
    public function __construct(private readonly FindingPresenter $presenter) {}

    public function list(IncidentAccess $access, Principal $viewer, string $filter, Paging $paging): FindingListPageData
    {
        try {
            $list = $this->presenter->list($access->incident, $viewer, SupportFilter::All, $filter);
        } catch (FilterException $e) {
            $all = $this->presenter->list($access->incident, $viewer, SupportFilter::All);

            return new FindingListPageData(new FindingListData([], $all->counts, $filter, $e->getMessage()), 0, 0, $paging->limit);
        }
        $page = $paging->slice($list->items);

        return new FindingListPageData(new FindingListData($page['rows'], $list->counts, $filter), $page['total'], $page['offset'], $paging->limit);
    }
}
