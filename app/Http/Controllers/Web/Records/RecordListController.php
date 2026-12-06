<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Records;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\RecordPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RecordListController extends Controller
{
    private const int PAGE = 25;

    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, RecordPages $pages): Response
    {
        return Inertia::render('Records/Index', ['list' => $pages->list(
            $this->access($request),
            $this->principal($request),
            mb_substr(trim($request->string('filter')->toString()), 0, 1000),
            max(0, $request->integer('offset')),
            self::PAGE,
        )]);
    }
}
