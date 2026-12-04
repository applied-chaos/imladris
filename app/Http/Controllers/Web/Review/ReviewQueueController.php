<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Review;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Review\ReviewPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReviewQueueController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, ReviewPresenter $presenter): Response
    {
        return Inertia::render('Review/Index', [
            'queue' => $presenter->queue($this->access($request)->incident, $this->principal($request), null, null),
        ]);
    }
}
