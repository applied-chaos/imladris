<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Exports\ExportsController;
use App\Http\Controllers\Web\Exports\TimelineExportController;
use App\Http\Controllers\Web\Markings\MarkingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/markings', MarkingsController::class)->name('incidents.markings');
    Route::get('/exports', ExportsController::class)->name('incidents.export-jobs');
    Route::get('/timeline/export', TimelineExportController::class)->name('incidents.timeline.export');
});
