<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Assertions\AssertionPageController;
use App\Http\Controllers\Web\Assertions\AssertionsListController;
use App\Http\Controllers\Web\Assertions\ReviewQueueController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{incident}/assertions', AssertionsListController::class)->name('assertions');
Route::get('/incidents/{incident}/assertions/{assertion}', AssertionPageController::class)->name('assertions.show');
Route::get('/incidents/{incident}/review', ReviewQueueController::class)->name('assertions.review');
