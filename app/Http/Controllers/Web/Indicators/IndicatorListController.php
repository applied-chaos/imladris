<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Indicators;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Indicators\PatternType;
use App\Indicators\Validity;
use App\Web\IndicatorPages;
use App\Web\Paging;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IndicatorListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, IndicatorPages $pages): Response
    {
        return Inertia::render('Indicators/Index', ['page' => $pages->list(
            $this->access($request),
            $this->principal($request),
            $request->enum('pattern_type', PatternType::class),
            $request->enum('valid', Validity::class),
            $request->string('filter')->toString(),
            Paging::from($request),
        )]);
    }
}
