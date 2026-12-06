<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Observations;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Observations\Kind;
use App\Observations\VerdictValue;
use App\Records\ReviewState;
use App\Web\ObservationPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ObservationListController extends Controller
{
    private const int PAGE = 25;

    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, ObservationPages $pages): Response
    {
        return Inertia::render('Observations/Index', ['list' => $pages->list(
            $this->access($request),
            $this->principal($request),
            $request->enum('kind', Kind::class),
            trim($request->string('q')->toString()),
            mb_substr(trim($request->string('filter')->toString()), 0, 1000),
            max(0, $request->integer('offset')),
            self::PAGE,
            $request->boolean('merged'),
            $request->enum('review_state', ReviewState::class),
            $request->enum('verdict', VerdictValue::class),
        )]);
    }
}
