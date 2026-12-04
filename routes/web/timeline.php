<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Timeline\ExportController;
use App\Http\Controllers\Web\Timeline\TimelineController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}/timeline')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/', TimelineController::class)->name('timeline.index');
    Route::get('/export', ExportController::class)->name('timeline.export');
});
