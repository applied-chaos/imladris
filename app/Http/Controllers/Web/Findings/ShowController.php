<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Findings;

use App\Data\FindingPageData;
use App\Findings\FindingHistory;
use App\Findings\FindingPresenter;
use App\Findings\Findings;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ShowController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $finding, Findings $findings, FindingPresenter $presenter, FindingHistory $history): Response
    {
        $incident = $this->access($request)->incident;
        $record = $findings->find($incident, $finding);

        return Inertia::render('Findings/Show', [
            'page' => new FindingPageData($presenter->detail($incident, $record, $this->principal($request)), $history->for($record)),
        ]);
    }
}
