<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Observations;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\ClaimPages;
use App\Web\ObservationPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ObservationShowController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $observation, ObservationPages $pages, ClaimPages $claims): Response|RedirectResponse
    {
        if (ClaimPages::isClaimCode($observation)) {
            return redirect($claims->pathFor($this->access($request)->incident, $observation) ?? abort(404));
        }

        $focus = $request->query('focus');

        return Inertia::render('Observations/Show', ['focus' => is_string($focus) && ClaimPages::isClaimCode($focus) ? $focus : null, 'page' => $pages->show($this->access($request), $this->principal($request), $observation, $request->query('review') === 'include_proposed')]);
    }
}
