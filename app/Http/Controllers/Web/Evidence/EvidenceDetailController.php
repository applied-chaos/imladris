<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\EvidencePages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EvidenceDetailController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $evidence, EvidencePages $pages): Response
    {
        return Inertia::render('Evidence/Show', ['page' => $pages->detail($this->access($request), $this->principal($request), $evidence)]);
    }
}
