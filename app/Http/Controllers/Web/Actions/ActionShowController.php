<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Actions;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\ActionPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActionShowController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $action, ActionPages $pages): Response
    {
        return Inertia::render('Actions/Show', ['page' => $pages->show($this->access($request), $this->principal($request), $action)]);
    }
}
