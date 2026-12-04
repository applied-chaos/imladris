<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Imports\ImportsController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/imports', ImportsController::class)->name('incidents.imports');
    Route::get('/imports/{import}', ImportsController::class)->where(['import' => 'IM-\d+'])->name('incidents.imports.show');
});
