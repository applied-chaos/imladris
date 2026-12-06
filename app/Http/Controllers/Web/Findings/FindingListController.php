<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Findings;

use App\Data\FindingListData;
use App\Filters\FilterException;
use App\Findings\FindingPresenter;
use App\Findings\SupportFilter;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class FindingListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, FindingPresenter $presenter): Response
    {
        $incident = $this->access($request)->incident;
        $filter = mb_substr(trim($request->string('filter')->toString()), 0, 1000);
        try {
            $list = $presenter->list($incident, $this->principal($request), SupportFilter::All, $filter);
        } catch (FilterException $e) {
            $all = $presenter->list($incident, $this->principal($request), SupportFilter::All);
            $list = new FindingListData([], $all->counts, $filter, $e->getMessage());
        }

        return Inertia::render('Findings/Index', ['findings' => $list]);
    }
}
