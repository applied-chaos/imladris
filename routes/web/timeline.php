<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Timeline\TimelinePageController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{incident}/timeline', TimelinePageController::class)->name('timeline');
