<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Findings\FindingPageController;
use App\Http\Controllers\Web\Findings\FindingsListController;
use App\Http\Controllers\Web\Findings\ReviewQueueController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{incident}/findings', FindingsListController::class)->name('findings');
Route::get('/incidents/{incident}/findings/{assertion}', FindingPageController::class)->name('findings.show');
Route::get('/incidents/{incident}/review', ReviewQueueController::class)->name('findings.review');
