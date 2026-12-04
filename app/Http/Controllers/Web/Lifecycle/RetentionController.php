<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Lifecycle;

use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use App\Http\RetentionOverviewPresenter;
use Inertia\Inertia;
use Inertia\Response;

final class RetentionController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(RetentionOverviewPresenter $overviews): Response
    {
        return Inertia::render('Lifecycle/Retention', ['overview' => $overviews->overview()]);
    }
}
