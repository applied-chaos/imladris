<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\OverviewBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OverviewController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, OverviewBuilder $overview): Response
    {
        return Inertia::render('Incidents/Overview', ['overview' => $overview->build($this->access($request), $this->principal($request))]);
    }
}
