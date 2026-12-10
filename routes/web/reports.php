<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Reports\ReportListController;
use App\Http\Controllers\Web\Reports\ReportPageController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{incident}/reports', ReportListController::class)->name('reports');
Route::get('/incidents/{incident}/reports/{report}', ReportPageController::class)->name('reports.show');
