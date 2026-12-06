<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Tags;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\TagPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IncidentTagsController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, TagPages $pages): Response
    {
        return Inertia::render('Tags/Incident', ['page' => $pages->for($this->access($request), $this->principal($request))]);
    }
}
