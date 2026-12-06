<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Review;

use App\Data\ReviewQueueData;
use App\Filters\FilterException;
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
        $incident = $this->access($request)->incident;
        $filter = $request->string('filter')->toString();
        $filterError = null;
        try {
            $queue = $presenter->queue($incident, $this->principal($request), null, null, null, $filter);
        } catch (FilterException $e) {
            $filterError = $e->getMessage();
            $queue = $presenter->queue($incident, $this->principal($request), null, null);
            $queue = new ReviewQueueData([], $queue->counts, $queue->agents, $queue->imports);
        }

        return Inertia::render('Review/Index', ['queue' => $queue, 'filter' => $filter, 'filter_error' => $filterError]);
    }
}
