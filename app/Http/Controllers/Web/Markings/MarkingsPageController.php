<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Markings;

use App\Data\MarkingsPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Records\Markings;
use App\Web\MarkingsOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MarkingsController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $overview = MarkingsOverview::for($access->incident, $principal);

        return Inertia::render('Markings/Index', ['markings' => new MarkingsPageData(
            $access->incident->default_tlp,
            $access->incident->default_pap,
            $overview['rows'],
            $overview['inheriting'],
            $access->role->atLeast(Role::Analyst),
            Markings::mayLoosen($access->incident, $principal),
        )]);
    }
}
