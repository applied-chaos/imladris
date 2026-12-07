<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Actions;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\ActionPages;
use App\Web\Paging;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActionListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, ActionPages $pages): Response
    {
        return Inertia::render('Actions/Index', ['page' => $pages->list($this->access($request), $this->principal($request), $request->string('filter')->toString(), Paging::from($request))]);
    }
}
