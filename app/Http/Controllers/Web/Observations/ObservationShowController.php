<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Observations;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\ObservationPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ObservationShowController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $observation, ObservationPages $pages): Response
    {
        return Inertia::render('Observations/Show', ['page' => $pages->show($this->access($request), $this->principal($request), $observation, $request->query('review') === 'include_proposed')]);
    }
}
