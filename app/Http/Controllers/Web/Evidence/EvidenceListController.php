<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\EvidencePages;
use App\Web\Paging;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EvidenceListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, EvidencePages $pages): Response
    {
        return Inertia::render('Evidence/Index', ['page' => $pages->list(
            $this->access($request),
            $this->principal($request),
            mb_substr(trim($request->string('filter')->toString()), 0, 1000),
            Paging::from($request),
        )]);
    }
}
