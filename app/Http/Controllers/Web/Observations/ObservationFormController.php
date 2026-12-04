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

/** New Observation and Add Verdict: both are Analyst forms over the same pickers. */
final class ObservationFormController extends Controller
{
    #[RequiresRole(Role::Analyst)]
    public function create(Request $request, string $code, ObservationPages $pages): Response
    {
        return Inertia::render('Observations/Create', ['form' => $pages->form($this->access($request), $this->principal($request), null)]);
    }

    #[RequiresRole(Role::Analyst)]
    public function verdict(Request $request, string $code, string $observation, ObservationPages $pages): Response
    {
        return Inertia::render('Observations/AddVerdict', ['form' => $pages->form($this->access($request), $this->principal($request), $observation)]);
    }
}
