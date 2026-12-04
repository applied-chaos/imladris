<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Lifecycle\ReportsController;
use App\Http\Controllers\Web\Lifecycle\RetentionController;
use App\Http\Controllers\Web\Lifecycle\StatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+', 'report' => 'RP-\d+'])->group(function (): void {
    Route::get('/status', StatusController::class)->name('incidents.status');
    Route::get('/reports/{report?}', ReportsController::class)->name('incidents.reports');
});

Route::get('/admin/retention', RetentionController::class)->name('admin.retention');
