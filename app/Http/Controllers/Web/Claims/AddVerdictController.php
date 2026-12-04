<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Claims;

use App\Data\VerdictTargetData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Observations\Observations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AddVerdictController extends Controller
{
    #[RequiresRole(Role::Analyst)]
    public function __invoke(Request $request, string $code, string $observation, Observations $observations): Response
    {
        $target = $observations->find($this->access($request)->incident, $observation);

        return Inertia::render('Claims/AddVerdict', ['target' => new VerdictTargetData($target->code, $target->name, $target->kind)]);
    }
}
