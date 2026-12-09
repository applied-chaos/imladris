<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Estate\EstateOverviewController;
use Illuminate\Support\Facades\Route;

Route::get('/estate', EstateOverviewController::class)->name('estate');
