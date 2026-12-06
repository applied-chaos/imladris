<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Lifecycle\ReportListController;
use App\Http\Controllers\Web\Lifecycle\ReportShowController;
use App\Http\Controllers\Web\Lifecycle\RetentionController;
use App\Http\Controllers\Web\Lifecycle\StatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/status', StatusController::class)->name('incidents.status');
    Route::get('/reports', ReportListController::class)->name('incidents.reports');
    Route::get('/reports/{report}', ReportShowController::class)->where(['report' => 'RP-\d+'])->name('incidents.reports.show');
});

Route::get('/admin/retention', RetentionController::class)->name('admin.retention');
