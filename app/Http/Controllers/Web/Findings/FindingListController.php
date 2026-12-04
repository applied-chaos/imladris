<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Findings;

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
        return Inertia::render('Findings/Index', [
            'findings' => $presenter->list($this->access($request)->incident, $this->principal($request), SupportFilter::All),
        ]);
    }
}
