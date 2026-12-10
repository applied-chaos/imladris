<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Http\Controllers\Controller;
use App\Incidents\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IncidentTreeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Incidents/Workspace', ['workspace' => Workspace::for($this->principal($request), null)]);
    }
}
