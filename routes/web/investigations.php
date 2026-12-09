<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Investigations\InvestigationListController;
use App\Http\Controllers\Web\Investigations\InvestigationPageController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{incident}/investigations', InvestigationListController::class)->name('investigations');
Route::get('/incidents/{incident}/investigations/{investigation}', InvestigationPageController::class)->name('investigations.show');
