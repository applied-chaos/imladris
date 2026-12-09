<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IncidentWorkspaceController extends Controller
{
    #[RequiresCapability(Capability::IncidentView)]
    public function __invoke(Request $request, string $incident): Response
    {
        return Inertia::render('Incidents/Workspace', ['workspace' => Workspace::for($this->principal($request), $this->incident($request))]);
    }
}
