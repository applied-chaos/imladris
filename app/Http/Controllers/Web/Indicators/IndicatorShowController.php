<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Indicators;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\IndicatorPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IndicatorShowController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $indicator, IndicatorPages $pages): Response
    {
        return Inertia::render('Indicators/Show', ['page' => $pages->show($this->access($request), $this->principal($request), $indicator)]);
    }
}
