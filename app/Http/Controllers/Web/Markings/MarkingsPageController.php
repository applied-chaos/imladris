<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Markings;

use App\Data\MarkingsPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\Capabilities;
use App\Web\MarkingsOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MarkingsPageController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, MarkingsOverview $markings): Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $caps = Capabilities::of($access, $principal);
        $overview = $markings->for($access->incident, $principal);

        return Inertia::render('Markings/Index', ['markings' => new MarkingsPageData(
            $access->incident->default_tlp,
            $access->incident->default_pap,
            $overview['rows'],
            $overview['inheriting'],
            $caps->write(),
            $caps->manage(),
        )]);
    }
}
