<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\MemberPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MembersController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, MemberPages $pages): Response
    {
        return Inertia::render('Incidents/Members', ['members' => $pages->for($this->access($request), $this->principal($request))]);
    }
}
